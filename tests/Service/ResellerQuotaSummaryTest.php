<?php

namespace App\Tests\Service;

use App\Entity\Quota;
use App\Entity\SimType;
use App\Entity\User;
use App\Service\ResellerQuotaSummary;
use App\Service\SimOrderAvailability;
use PHPUnit\Framework\TestCase;

final class ResellerQuotaSummaryTest extends TestCase
{
    private function summary(array $types = []): ResellerQuotaSummary
    {
        $availability = new SimOrderAvailability();
        $repository = $this->createMock(\App\Repository\SimTypeRepository::class);
        $repository->method('findCatalogWithQuotas')->willReturn($types);
        return new ResellerQuotaSummary($availability, $repository, new \App\Service\SimTypeVisuals(sys_get_temp_dir(), $availability, new \Psr\Log\NullLogger()),
            new \Symfony\Component\Asset\Packages(new \Symfony\Component\Asset\PathPackage('/assets', new \Symfony\Component\Asset\VersionStrategy\EmptyVersionStrategy())));
    }
    public function testDisplayedBalancesAreExactlyThoseUsedByTheOrderService(): void
    {
        $user = (new User())->setQuotas((new Quota())->setNom('Starter')->setSim5Quota('20')->setSim10Quota('30')->setSim15Quota('0')->setSim20Quota('10'))
            ->setSim5Usage(3)->setSim10Usage(31)->setSim15Usage(0)->setSim20Usage(1);
        $availability = new SimOrderAvailability();
        $types = [];
        foreach ([20, 30, 0, 10] as $index => $limit) {
            $type = (new SimType())->setNom('Type '.$index)->setPrix('5.00')->setCode('type-'.$index);
            (new \ReflectionProperty(SimType::class, 'id'))->setValue($type, $index + 1);
            $type->setQuotaLimit($user->getQuotas(), $limit);
            $user->usageFor($type, true)->setUsed([3, 31, 0, 1][$index]);
            $types[] = $type;
        }
        $summary = $this->summary($types)->forUser($user);
        self::assertSame(26, $summary['totalRemaining']);
        foreach ($summary['rows'] as $row) {
            $type = $types[$row['id'] - 1];
            self::assertSame($availability->getRemainingChapelets($user, $type), $row['remaining']);
        }
        self::assertSame(4, count($summary['rows']));
        self::assertSame('available', $summary['state']);
    }

    public function testNoAssignmentIsDifferentFromAnExhaustedAssignment(): void
    {
        $service = $this->summary();
        $user = new User();
        self::assertSame('unassigned', $service->forUser($user)['state']);
        $user->setQuotas((new Quota())->setNom('Starter')->setSim5Quota('0')->setSim10Quota('0')->setSim15Quota('0')->setSim20Quota('0'));
        self::assertSame('exhausted', $service->forUser($user)['state']);
        self::assertSame('Starter', $service->forUser($user)['name']);
    }
}

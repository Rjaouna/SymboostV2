<?php

namespace App\Service;

use App\Entity\SurpriseCampaign;
use App\Repository\SimTypeRepository;
use App\Repository\UserRepository;

final class SurpriseCampaignConfiguration
{
    public function __construct(private readonly SimTypeRepository $simTypes, private readonly UserRepository $users) {}

    /** @param array<string, mixed> $data */
    public function saveStep(SurpriseCampaign $campaign, int $step, array $data): void
    {
        if (!in_array($campaign->effectiveStatus(), ['draft', 'paused', 'scheduled'], true)) {
            throw new \DomainException('Suspendez la campagne avant de modifier sa programmation.');
        }
        if ($step > $campaign->getCompletedStep() + 1 || $step < 1 || $step > 4) {
            throw new \DomainException('Enregistrez les étapes précédentes avant de continuer.');
        }
        if ($step === 1) {
            $name = trim($this->string($data, 'name'));
            $type = $this->simTypes->find($this->integer($data, 'simType', 1, PHP_INT_MAX));
            if ($name === '' || mb_strlen($name) > 160) { throw new \DomainException('Le nom de la campagne doit contenir entre 1 et 160 caractères.'); }
            if ($type === null) { throw new \DomainException('Sélectionnez un type de carte SIM existant.'); }
            if ($campaign->getSimType()?->getId() !== $type->getId()) { $campaign->setUnitPriceCents(null); }
            $campaign->setName($name)->setSimType($type)->setQuantity($this->integer($data, 'quantity', 1, 10000));
        } elseif ($step === 2) {
            $timezone = new \DateTimeZone($campaign->getTimezone());
            $start = $this->date($this->string($data, 'startDate'), $timezone);
            $end = $this->date($this->string($data, 'endDate'), $timezone)->modify('+1 day');
            if ($end <= $start || $end > $start->modify('+366 days')) { throw new \DomainException('La période doit durer de 1 à 366 jours, avec une fin postérieure au début.'); }
            $dailyStart = $this->string($data, 'dailyStart');
            $dailyEnd = $this->string($data, 'dailyEnd');
            foreach ([$dailyStart, $dailyEnd] as $hour) {
                if (!preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D', $hour)) { throw new \DomainException('Renseignez une plage horaire quotidienne valide.'); }
            }
            if ($dailyEnd <= $dailyStart) { throw new \DomainException('La plage quotidienne doit commencer et se terminer dans la même journée.'); }
            $utc = new \DateTimeZone('UTC');
            $campaign->setStartsAt($start->setTimezone($utc))->setEndsAt($end->setTimezone($utc))->setDailyStart($dailyStart)->setDailyEnd($dailyEnd);
        } elseif ($step === 3) {
            $campaign->setAppearancesPerDay($this->integer($data, 'appearancesPerDay', 1, 48))
                ->setDisplayMinutes($this->integer($data, 'displayMinutes', 1, 120))
                ->setClaimMinutes($this->integer($data, 'claimMinutes', 1, 120));
            $this->validateWindow($campaign);
        } else {
            $maxWinners = $this->integer($data, 'maxWinners', 1, 100000);
            $perReseller = $this->integer($data, 'maxWinsPerReseller', 1, $maxWinners);
            if ($maxWinners < $campaign->getWinsCount()) { throw new \DomainException('Le nombre de gagnants ne peut pas être inférieur aux cadeaux déjà attribués.'); }
            $audience = $this->string($data, 'audience');
            if (!in_array($audience, ['all', 'selected'], true)) { throw new \DomainException('Choisissez les revendeurs autorisés à participer.'); }
            $ids = $data['resellers'] ?? [];
            if (!is_array($ids) || count($ids) > 10000) { throw new \DomainException('La sélection de revendeurs est invalide.'); }
            $resellers = [];
            foreach ($ids as $id) {
                if (!is_scalar($id) || !ctype_digit((string) $id)) { throw new \DomainException('La sélection de revendeurs est invalide.'); }
                $user = $this->users->find((int) $id);
                if ($user === null || $user->getType() !== 'Revendeur' || !$user->isVerified() || !$user->getCodeClient()) {
                    throw new \DomainException('La sélection contient un compte revendeur non activé.');
                }
                $resellers[(int) $id] = $user;
            }
            if ($audience === 'selected' && $resellers === []) { throw new \DomainException('Sélectionnez au moins un revendeur éligible.'); }
            $campaign->setMaxWinners($maxWinners)->setMaxWinsPerReseller($perReseller)->setAudience($audience)->setResellers($audience === 'selected' ? array_values($resellers) : []);
        }
        $campaign->setCompletedStep(max($campaign->getCompletedStep(), $step));
        $campaign->renewSchedule();
        $campaign->touch();
    }

    public function validateActivation(SurpriseCampaign $campaign, \DateTimeImmutable $now): void
    {
        if ($campaign->getCompletedStep() < 4 || $campaign->getSimType() === null || $campaign->getStartsAt() === null || $campaign->getEndsAt() === null) {
            throw new \DomainException('Complétez les quatre étapes de programmation avant de lancer la campagne.');
        }
        if ($campaign->getEndsAt() <= $now) { throw new \DomainException('La période est terminée. Modifiez les dates avant de lancer la campagne.'); }
        if ($campaign->getRemainingGifts() < 1) { throw new \DomainException('Tous les cadeaux de cette campagne ont déjà été attribués.'); }
        $this->validateWindow($campaign);
        if ($campaign->getAudience() === 'selected' && $campaign->getResellers()->isEmpty()) { throw new \DomainException('La campagne ne contient aucun revendeur éligible.'); }
    }

    private function validateWindow(SurpriseCampaign $campaign): void
    {
        [$startHour, $startMinute] = array_map('intval', explode(':', $campaign->getDailyStart()));
        [$endHour, $endMinute] = array_map('intval', explode(':', $campaign->getDailyEnd()));
        if (($endHour * 60 + $endMinute - $startHour * 60 - $startMinute) < $campaign->getAppearancesPerDay() * $campaign->getDisplayMinutes()) {
            throw new \DomainException('La plage quotidienne est trop courte pour toutes les apparitions. Réduisez leur nombre ou leur durée.');
        }
        if ($campaign->getClaimMinutes() > $campaign->getDisplayMinutes()) { throw new \DomainException('Le délai de réclamation ne peut pas dépasser la durée d’affichage du cadeau.'); }
    }

    /** @param array<string, mixed> $data */
    private function integer(array $data, string $key, int $min, int $max): int
    {
        $value = $data[$key] ?? null;
        if (!is_scalar($value) || ($number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]])) === false) {
            $labels = ['simType' => 'type de SIM', 'quantity' => 'quantité', 'appearancesPerDay' => 'apparitions par jour', 'displayMinutes' => 'durée d’affichage', 'claimMinutes' => 'délai de réclamation', 'maxWinners' => 'nombre de gagnants', 'maxWinsPerReseller' => 'gains par revendeur'];
            throw new \DomainException(sprintf('La valeur « %s » doit être un entier compris entre %d et %d.', $labels[$key] ?? $key, $min, $max));
        }
        return $number;
    }

    /** @param array<string, mixed> $data */
    private function string(array $data, string $key): string
    {
        $value = $data[$key] ?? '';
        if (!is_string($value)) { throw new \DomainException('Les informations du formulaire sont invalides.'); }
        return $value;
    }

    private function date(string $value, \DateTimeZone $timezone): \DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, $timezone);
        if ($date === false || $date->format('Y-m-d') !== $value) { throw new \DomainException('Renseignez des dates de début et de fin valides.'); }
        return $date;
    }
}

<?php

namespace App\Service;

use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

final class OrderScanSelection
{
    public static function ids(mixed $values): array
    {
        if (!is_array($values) || count($values) > 1000) throw new BadRequestHttpException('La sélection de commandes est invalide.');
        $ids = [];
        foreach ($values as $value) {
            if ((!is_int($value) && !is_string($value)) || filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
                throw new BadRequestHttpException('La sélection de commandes est invalide.');
            }
            $ids[] = (int) $value;
        }
        return array_values(array_unique($ids));
    }
}

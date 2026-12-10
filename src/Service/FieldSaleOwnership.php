<?php

namespace App\Service;

use App\Entity\User;
use Doctrine\ORM\QueryBuilder;

/** Old sales only have a display name. Ambiguous names must never grant ownership. */
final class FieldSaleOwnership
{
    public static function apply(QueryBuilder $query, User $seller, string $alias = 'o'): QueryBuilder
    {
        return $query->andWhere('('.$alias.'.fieldSeller = :fieldSeller OR ('.$alias.'.fieldSeller IS NULL AND '.$alias.'.soldBy = :fieldSellerName'
            .' AND NOT EXISTS (SELECT otherSeller.id FROM '.User::class.' otherSeller WHERE otherSeller.nomResponsable = :fieldSellerName AND otherSeller.id != :fieldSeller)))')
            ->setParameter('fieldSeller', $seller)->setParameter('fieldSellerName', $seller->getNomResponsable());
    }
}

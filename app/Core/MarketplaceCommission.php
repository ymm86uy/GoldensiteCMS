<?php
declare(strict_types=1);
namespace App\Core;

final class MarketplaceCommission
{
    public static function rate(mixed $percentage): int
    {
        return Money::cents($percentage, 10000);
    }

    /** Integer minor units; the existing Marketplace currently prices in USD. */
    public static function quote(int $totalCents, int $basisPoints): array
    {
        if ($totalCents < 1 || $totalCents > 1999999980 || $basisPoints < 0 || $basisPoints > 10000) {
            throw new \InvalidArgumentException('Revisa el importe y la comisión entre 0 y 100 %.');
        }
        // Round half up without floating point or a large intermediate product.
        $commission = intdiv($totalCents, 10000) * $basisPoints
            + intdiv(($totalCents % 10000) * $basisPoints + 5000, 10000);
        return ['total_cents'=>$totalCents, 'commission_bps'=>$basisPoints,
            'platform_commission_cents'=>$commission, 'vendor_earnings_cents'=>$totalCents-$commission];
    }
}

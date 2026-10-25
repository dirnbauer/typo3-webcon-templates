<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Form\Model;

/**
 * The unit of a retention period. The backed values are what the scheduler
 * task stores (tx_scheduler_task.webcon_templates_retention_unit).
 */
enum RetentionUnit: string
{
    case Days = 'days';
    case Weeks = 'weeks';
    case Months = 'months';
    case Years = 'years';

    /**
     * "d", "day", "days", "w", "week", "m", "month", "y", "year", … (case-insensitive).
     * "m" is months: a retention period has no minutes.
     */
    public static function fromToken(string $token): ?self
    {
        return match (strtolower($token)) {
            'd', 'day', 'days' => self::Days,
            'w', 'week', 'weeks' => self::Weeks,
            'm', 'month', 'months' => self::Months,
            'y', 'year', 'years' => self::Years,
            default => null,
        };
    }

    public function singular(): string
    {
        return substr($this->value, 0, -1);
    }
}

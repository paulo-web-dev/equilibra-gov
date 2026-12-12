<?php

namespace App\Enums;

/**
 * What the company files for a contract: the request when its tax burden
 * rises (LC 214/2025, art. 376) or its reply when the public body may reduce
 * the price de ofício (art. 375).
 */
enum ClaimKind: string
{
    case Request = 'pedido_reequilibrio';
    case Defense = 'manifestacao_reducao';

    public function label(): string
    {
        return match ($this) {
            self::Request => 'Pedido de reequilíbrio',
            self::Defense => 'Manifestação sobre a redução',
        };
    }

    /** Route segment (/contratos/{id}/pleito/{slug}). */
    public function slug(): string
    {
        return match ($this) {
            self::Request => 'pedido',
            self::Defense => 'manifestacao',
        };
    }

    public static function fromSlug(string $slug): ?self
    {
        foreach (self::cases() as $kind) {
            if ($kind->slug() === $slug || $kind->value === $slug) {
                return $kind;
            }
        }

        return null;
    }

    /** The portfolio group that calls for this filing. */
    public function category(): ReportCategory
    {
        return match ($this) {
            self::Request => ReportCategory::AwaitRequest,
            self::Defense => ReportCategory::Reduce,
        };
    }

    public static function forCategory(ReportCategory $category): ?self
    {
        return match ($category) {
            ReportCategory::AwaitRequest => self::Request,
            ReportCategory::Reduce => self::Defense,
            default => null,
        };
    }
}

<?php

namespace App\Domain\Extraction\Data;

/**
 * A contract field the extraction looks for.
 */
final readonly class FieldDefinition
{
    /**
     * @param  list<string>  $choices  allowed values when the type is Choice
     */
    public function __construct(
        public string $key,
        public string $label,
        public FieldType $type,
        public string $instructions,
        public array $choices = [],
    ) {}
}

<?php
namespace Thinkawitch\FdtBin;

/**
 * Parsed .fdt table definition.
 */
readonly class Fdt
{
    /**
     * @param list<string> $keyNames
     * @param list<Field>  $fields
     * @param list<Entry>  $entries
     */
    public function __construct(
        public string $bin,
        public string $pnt,
        public string $keys,
        public array $keyNames,
        public array $fields,
        public array $entries,
    ) {}
}
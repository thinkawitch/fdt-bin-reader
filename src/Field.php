<?php
namespace Thinkawitch\FdtBin;

/**
 * Field definition from .fdt schema.
 */
readonly class Field
{
    public function __construct(
        public string $name,
        public int $size,
        public int $rep,
        public int $level,
        public int $members,
        public int $type,
    ) {}
}
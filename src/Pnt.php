<?php
namespace Thinkawitch\FdtBin;

/**
 * Parsed .pnt fixed-width index.
 */
readonly class Pnt
{
    /**
     * @param list<string|int> $keys
     * @param list<int>        $offs
     */
    public function __construct(
        public array $keys,
        public array $offs,
    ) {}
}
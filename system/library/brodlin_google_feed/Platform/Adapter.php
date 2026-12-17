<?php
declare(strict_types=1);
namespace Brodlin\GoogleFeed\Platform;

interface Adapter {
    public function context(array $profile): array;
    public function rows(array $context): \Generator;
    public function sharedGtins(array $context): array;
    public function close(): void;
}

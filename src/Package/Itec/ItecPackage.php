<?php

declare(strict_types=1);

namespace Lens\Bundle\LpmBundle\Package\Itec;

use DateTimeImmutable;
use Lens\Bundle\LpmBundle\Package\Package;
use Symfony\Component\Uid\Uuid;

abstract readonly class ItecPackage extends Package
{
    /**
     * @param array<string, string> $topics
     * @param array<string, string> $levels
     * @param list<string> $parts
     */
    final public function __construct(
        Uuid $id,
        int $filesize,
        DateTimeImmutable $modifiedAt,
        public int $originalId,
        public string $title,
        public string $locale,
        public string $course,
        public Features $features,
        public array $topics,
        public array $levels,
        public array $parts,
    ) {
        parent::__construct($id, $filesize, $modifiedAt);
    }

    protected static function create(array $data): static
    {
        return new static(
            Uuid::fromString($data['id']),
            $data['filesize'],
            new DateTimeImmutable($data['modified_at']),
            $data['original_id'],
            $data['title'],
            $data['locale'],
            $data['course'],
            Features::fromArray($data['features'] ?? []),
            $data['topics'] ?? [],
            $data['levels'] ?? [],
            $data['parts'] ?? [],
        );
    }
}

<?php

declare(strict_types=1);

namespace Lens\Bundle\LpmBundle\Package;

use DateTimeImmutable;
use Lens\Bundle\LpmBundle\PackageType;
use Symfony\Component\Uid\Uuid;

final readonly class Document extends Package
{
    public const PackageType TYPE = PackageType::Document;

    public function __construct(
        Uuid $id,
        int $filesize,
        DateTimeImmutable $modifiedAt,
        public string $name,
        public string $title,
        public string $theme,
    ) {
        parent::__construct($id, $filesize, $modifiedAt);
    }

    protected static function create(array $data): static
    {
        return new self(
            Uuid::fromString($data['id']),
            $data['filesize'],
            new DateTimeImmutable($data['modified_at']),
            $data['name'],
            $data['title'],
            $data['theme'],
        );
    }
}

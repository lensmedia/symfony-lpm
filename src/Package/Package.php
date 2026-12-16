<?php

declare(strict_types=1);

namespace Lens\Bundle\LpmBundle\Package;

use DateTimeImmutable;
use Lens\Bundle\LpmBundle\Exception\LpmException;
use Lens\Bundle\LpmBundle\PackageType;
use Symfony\Component\Uid\Uuid;

abstract readonly class Package
{
    public function __construct(
        public Uuid $id,
        public int $filesize,
        public DateTimeImmutable $modifiedAt,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     *
     * @throws LpmException
     */
    public static function fromArray(array $data): self
    {
        $type = PackageType::tryFrom($data['type']);
        if (null === $type) {
            throw new LpmException(sprintf('Unknown package type "%s".', $data['type']));
        }

        $class = $type->class();

        return $class::create($data);
    }

    /**
     * @param array<string, mixed> $data
     */
    abstract protected static function create(array $data): static;

    public function type(): PackageType
    {
        return static::TYPE;
    }
}

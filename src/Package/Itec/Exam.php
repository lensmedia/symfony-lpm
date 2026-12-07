<?php

declare(strict_types=1);

namespace Lens\Bundle\LpmBundle\Package\Itec;

use Lens\Bundle\LpmBundle\PackageType;

final readonly class Exam extends ItecPackage
{
    public const PackageType TYPE = PackageType::Exam;
}

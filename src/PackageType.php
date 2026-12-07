<?php

declare(strict_types=1);

namespace Lens\Bundle\LpmBundle;

use Lens\Bundle\LpmBundle\Package\Document;
use Lens\Bundle\LpmBundle\Package\Itec\Assessment;
use Lens\Bundle\LpmBundle\Package\Itec\Exam;
use Lens\Bundle\LpmBundle\Package\Itec\Exercise;
use Lens\Bundle\LpmBundle\Package\Package;

enum PackageType: string
{
    case Document = 'document';
    case Exam = 'exam';
    case Exercise = 'exercise';
    case Assessment = 'assessment';

    /** @return class-string<Package> */
    public function class(): string
    {
        return match ($this) {
            self::Document => Document::class,
            self::Exam => Exam::class,
            self::Exercise => Exercise::class,
            self::Assessment => Assessment::class,
        };
    }
}

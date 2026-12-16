<?php

declare(strict_types=1);

namespace App\Import;

final class ImportResult
{
    public int $feedings = 0;
    public int $weights = 0;
    public int $alreadyImported = 0;
    public int $overlapping = 0;
}

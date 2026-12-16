<?php

namespace App;

use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    /**
     * Every time is stored and computed in UTC. Doctrine's datetime columns carry no zone, so the
     * process zone is what a value is read back in; pinning it here means dev, test and prod agree
     * regardless of the image's php.ini. The API writes ISO 8601 with an offset and the browser
     * shows local time.
     */
    public function boot(): void
    {
        date_default_timezone_set('UTC');

        parent::boot();
    }

    /**
     * @return list<string> An array of allowed values for APP_ENV
     */
    private function getAllowedEnvs(): array
    {
        return ['prod', 'dev', 'test'];
    }
}

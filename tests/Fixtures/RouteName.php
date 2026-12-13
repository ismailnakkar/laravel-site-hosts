<?php

declare(strict_types=1);

namespace SiteHosts\Tests\Fixtures;

/** The test app's route names as a backed enum, which route() takes as Laravel's does. */
enum RouteName: string
{
    case page = 'page';
    case ping = 'api.ping';
}

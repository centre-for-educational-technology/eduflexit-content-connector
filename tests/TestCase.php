<?php

namespace EduFlexit\ContentConnector\Tests;

use EduFlexit\ContentConnector\ContentConnectorServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [ContentConnectorServiceProvider::class];
    }
}

<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        $app = parent::createApplication();

        $app['config']->set([
            'filesystems.disks.public.root' => storage_path('framework/testing/disks/public'),
            'filesystems.disks.local.root' => storage_path('framework/testing/disks/local'),
        ]);

        return $app;
    }
}

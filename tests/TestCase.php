<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\ParallelTesting;

abstract class TestCase extends BaseTestCase
{
    /**
     * Ensure every parallel process gets its own isolated test database so
     * PostgreSQL DDL (migrate:fresh / DROP TABLE) from one process never
     * collides with DML from another process (deadlocks / missing tables).
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        if (ParallelTesting::inParallel() && ! ParallelTesting::token()) {
            $_SERVER['TEST_TOKEN'] = uniqid('', true).'_'.getmypid();
        }
    }
}

<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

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

        $parallel = (bool) (
            $_SERVER['LARAVEL_PARALLEL_TESTING'] ?? $_ENV['LARAVEL_PARALLEL_TESTING'] ?? getenv('LARAVEL_PARALLEL_TESTING')
        );
        $token = $_SERVER['TEST_TOKEN'] ?? $_ENV['TEST_TOKEN'] ?? getenv('TEST_TOKEN');

        if ($parallel && ! $token) {
            $_SERVER['TEST_TOKEN'] = uniqid('', true).'_'.getmypid();
        }
    }
}

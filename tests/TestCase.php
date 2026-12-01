<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Seed default roles, permissions, settings, leave/application types and the default shift.
     */
    protected bool $seed = true;
}

<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Loads the catalog once per worker. Each test then runs in a transaction. */
    protected bool $seed = true;
}

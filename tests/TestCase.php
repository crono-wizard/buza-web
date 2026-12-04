<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * @vite renders nothing in tests: they depend neither on `npm run dev`
     * (public/hot would inject the dev server's <script>) nor on public/build
     * (CI runs them without building). A test that needs the real tags calls
     * $this->withVite().
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }
}

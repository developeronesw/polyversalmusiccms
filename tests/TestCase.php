<?php
namespace Tests;
abstract class TestCase extends \Illuminate\Foundation\Testing\TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.testing.page_paths'=>[resource_path('js/Pages')],'inertia.testing.page_extensions'=>['vue']]);
    }
}

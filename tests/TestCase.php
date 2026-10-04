<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Sebagian besar fitur kini butuh operator. Set false pada test yang
     * memang menguji alur tamu (mis. halaman login).
     */
    protected bool $authenticate = true;

    protected ?User $operator = null;

    protected function setUp(): void
    {
        parent::setUp();

        if ($this->authenticate) {
            $this->operator = User::factory()->admin()->create();
            $this->actingAs($this->operator);
        }
    }
}

<?php

namespace Tests\Feature;

use Tests\TestCase;

class LivenessTest extends TestCase
{
    public function test_application_exposes_its_liveness_probe(): void
    {
        $this->get('/up')->assertOk();
    }
}

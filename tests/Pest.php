<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

// Tests unitaires : application démarrée (traductions, façades) mais sans base de données.
pest()->extend(TestCase::class)
    ->in('Unit');

<?php

declare(strict_types=1);

namespace setasign\Fpdi\unit;

use setasign\Fpdi\Fpdi;

require_once __DIR__ . '/FpdiTraitTest.php';

class FpdiTest extends FpdiTraitTest
{
    public function getInstance()
    {
        return new Fpdi();
    }
}

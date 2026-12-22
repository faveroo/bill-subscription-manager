<?php

namespace App\Enums;

enum CommitmentKind: string
{
    case Fixed = 'fixed';
    case Variable = 'variable';
    case Installment = 'installment';
    case Contract = 'contract';
}

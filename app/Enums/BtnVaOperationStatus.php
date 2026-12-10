<?php

namespace App\Enums;

enum BtnVaOperationStatus: string
{
    case Prepared = 'prepared';
    case Sending = 'sending';
    case Succeeded = 'succeeded';
    case Rejected = 'rejected';
    case Unknown = 'unknown';
    case Reconciled = 'reconciled';
}

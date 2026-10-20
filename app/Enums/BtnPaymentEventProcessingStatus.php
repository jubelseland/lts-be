<?php

namespace App\Enums;

enum BtnPaymentEventProcessingStatus: string
{
    case Received = 'received';
    case Processed = 'processed';
    case ReconciliationRequired = 'reconciliation_required';
    case ConflictingDuplicate = 'conflicting_duplicate';
}

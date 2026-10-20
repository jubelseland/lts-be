<?php

namespace App\Enums;

enum BtnVirtualAccountStatus: string
{
    case Prepared = 'prepared';
    case Active = 'active';
    case Inactive = 'inactive';
    case UpdateUnknown = 'update_unknown';
    case InquiryUnknown = 'inquiry_unknown';
    case Rejected = 'rejected';
    case Deleted = 'deleted';
}

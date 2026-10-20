<?php

namespace App\Exceptions;

use Exception;

final class BtnStatusInquiryIdentifierUnavailable extends Exception
{
    public function __construct()
    {
        parent::__construct('A trusted BTN Transfer VA Inquiry identifier is not available for this VA transaction.');
    }
}

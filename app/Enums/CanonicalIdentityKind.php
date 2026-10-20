<?php

namespace App\Enums;

enum CanonicalIdentityKind: string
{
    case Person = 'person';
    case Organization = 'organization';
}

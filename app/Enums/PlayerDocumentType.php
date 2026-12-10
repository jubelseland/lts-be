<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum PlayerDocumentType: string implements HasLabel
{
    case BirthCertificate = 'birth_certificate';
    case FamilyCard = 'family_card';
    case IdentityDocument = 'identity_document';
    case Other = 'other';

    public function getLabel(): string
    {
        return match ($this) {
            self::BirthCertificate => 'Akta Kelahiran',
            self::FamilyCard => 'Kartu Keluarga',
            self::IdentityDocument => 'Dokumen Identitas',
            self::Other => 'Lainnya',
        };
    }
}

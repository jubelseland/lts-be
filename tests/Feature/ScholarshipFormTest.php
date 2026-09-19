<?php

use App\Filament\App\Resources\Scholarships\ScholarshipResource;
use App\Models\Scholarship;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;

test('scholarship discount type is a required select with database-safe options', function (): void {
    $discountType = collect(ScholarshipResource::formComponents())
        ->first(fn ($component): bool => $component->getName() === 'discount_type');

    expect($discountType)
        ->toBeInstanceOf(Select::class)
        ->and($discountType->getLabel())
        ->toBe('Jenis diskon')
        ->and($discountType->getOptions())
        ->toBe([
            'full' => 'Gratis penuh (100%)',
            'percentage' => 'Persentase (%)',
            'fixed' => 'Nominal tetap (Rp)',
        ])
        ->and($discountType->isRequired())->toBeTrue();
});

test('scholarship discount value explains its unit and percentage limit', function (): void {
    $discountValue = collect(ScholarshipResource::formComponents())
        ->first(fn ($component): bool => $component->getName() === 'discount_value');
    $maxValue = (new ReflectionProperty(TextInput::class, 'maxValue'))->getValue($discountValue);

    expect($discountValue)
        ->toBeInstanceOf(TextInput::class)
        ->and($discountValue->getMinValue())->toBe(0)
        ->and($maxValue)->toBeInstanceOf(Closure::class);
});

test('scholarship percentage discount is capped at one hundred when saved', function (): void {
    $scholarship = Scholarship::factory()->create([
        'discount_type' => 'percentage',
        'discount_value' => 125,
    ]);

    expect($scholarship->discount_value)->toBe('100.00');
});

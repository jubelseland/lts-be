<?php

use App\Filament\App\Resources\Students\RelationManagers\StudentDocumentsRelationManager;
use App\Models\Student;
use App\Models\StudentDocument;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Component;

test('student document upload form only asks for type and file', function (): void {
    $manager = (new ReflectionMethod(StudentDocumentsRelationManager::class, 'formComponents'))
        ->getDeclaringClass()
        ->newInstanceWithoutConstructor();
    $formComponentsMethod = new ReflectionMethod(StudentDocumentsRelationManager::class, 'formComponents');
    $formComponentsMethod->setAccessible(true);
    $components = $formComponentsMethod->invoke($manager);

    expect(array_map(
        fn (Component $component): ?string => $component->getName(),
        $components,
    ))->toBe(['document_type', 'file_path']);

    $documentType = $components[0];
    $file = $components[1];

    expect($documentType)
        ->toBeInstanceOf(Select::class)
        ->and($documentType->getOptions())
        ->toBe(StudentDocument::documentTypeOptions())
        ->and($file)
        ->toBeInstanceOf(FileUpload::class)
        ->and($file->isPreviewable())
        ->toBeFalse()
        ->and($file->shouldFetchFileInformation())
        ->toBeTrue();
});

test('student document web form uses the English WNA document types', function (): void {
    $manager = (new ReflectionMethod(StudentDocumentsRelationManager::class, 'formComponents'))
        ->getDeclaringClass()
        ->newInstanceWithoutConstructor();
    $ownerRecord = new ReflectionProperty(StudentDocumentsRelationManager::class, 'ownerRecord');
    $ownerRecord->setAccessible(true);
    $ownerRecord->setValue($manager, Student::factory()->make(['nationality' => Student::NATIONALITY_WNA]));

    $formComponentsMethod = new ReflectionMethod(StudentDocumentsRelationManager::class, 'formComponents');
    $formComponentsMethod->setAccessible(true);
    $components = $formComponentsMethod->invoke($manager);

    expect($components[0]->getOptions())->toBe([
        StudentDocument::TYPE_KITAS => 'KITAS',
        StudentDocument::TYPE_PASSPORT => 'Passport',
        StudentDocument::TYPE_LATEST_DIPLOMA => 'Latest Diploma',
    ]);
});

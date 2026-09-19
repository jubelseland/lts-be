<?php

namespace Database\Factories;

use App\Models\Student;
use App\Models\StudentDocument;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<StudentDocument> */
class StudentDocumentFactory extends Factory
{
    protected $model = StudentDocument::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'student_id' => Student::factory(), 'document_type' => StudentDocument::TYPE_FAMILY_CARD, 'file_path' => 'students/documents/example.pdf', 'original_name' => 'example.pdf', 'mime_type' => 'application/pdf', 'file_size' => 1024];
    }
}

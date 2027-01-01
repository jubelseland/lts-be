<?php

namespace App\Http\Requests;

use App\Exceptions\PhoneNumberValidationException;
use App\Models\Student;
use App\Services\PhoneNumberNormalizer;
use App\Support\EmailNormalizer;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePublicStudentRegistrationRequest extends FormRequest
{
    private const PERSON_NAME_PATTERN = "/\\A\\p{L}[\\p{L}\\s.'’-]*\\z/u";

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:150', 'regex:' . self::PERSON_NAME_PATTERN],
            'birth_date' => [
                'required',
                'date_format:Y-m-d',
                'before:today',
                'after:' . now()->subYears(30)->format('Y-m-d'),
            ],
            'gender' => ['required', Rule::in(['male', 'female'])],
            'nisn' => ['required', 'string', 'max:32', 'regex:' . Student::NIS_NISN_PATTERN],
            'origin_school' => ['required', 'string', 'min:3', 'max:150'],
            'address' => ['nullable', 'string', 'max:2000'],
            'guardian_name' => ['required', 'string', 'min:3', 'max:150', 'regex:' . self::PERSON_NAME_PATTERN],
            'guardian_relation' => ['required', Rule::in(['father', 'mother', 'guardian', 'other'])],
            'guardian_phone' => [
                'required',
                'string',
                'max:20',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (preg_match('/\A\+?[0-9]+\z/', (string) $value) !== 1) {
                        $fail('Nomor WhatsApp hanya boleh berisi angka (contoh: 081234567890 atau +6281234567890).');

                        return;
                    }

                    try {
                        app(PhoneNumberNormalizer::class)->normalize((string) $value, 'ID');
                    } catch (PhoneNumberValidationException) {
                        $fail('Format nomor WhatsApp tidak valid. Masukkan nomor aktif yang benar (contoh: 081234567890 atau +6281234567890).');
                    }
                },
            ],
            'email' => ['nullable', 'string', 'email:rfc', 'max:150'],
            'consent' => ['accepted'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama calon siswa wajib diisi.',
            'name.min' => 'Nama calon siswa minimal 3 karakter.',
            'name.max' => 'Nama calon siswa maksimal 150 karakter.',
            'name.regex' => 'Nama calon siswa hanya boleh berisi huruf, spasi, titik, apostrof, dan tanda hubung.',
            'birth_date.required' => 'Tanggal lahir wajib diisi.',
            'birth_date.date_format' => 'Tanggal lahir tidak valid. Pilih tanggal dari kalender.',
            'birth_date.before' => 'Tanggal lahir harus sebelum hari ini.',
            'birth_date.after' => 'Tanggal lahir terlalu lampau. Periksa kembali tanggal lahir calon siswa.',
            'gender.required' => 'Jenis kelamin wajib dipilih.',
            'gender.in' => 'Jenis kelamin yang dipilih tidak tersedia.',
            'nisn.required' => 'NIS/NISN wajib diisi.',
            'nisn.max' => 'NIS/NISN maksimal 32 karakter.',
            'nisn.regex' => 'NIS/NISN hanya boleh berisi angka, boleh dipisah titik, garis miring, atau tanda hubung.',
            'origin_school.required' => 'Nama sekolah asal wajib diisi.',
            'origin_school.min' => 'Nama sekolah asal minimal 3 karakter.',
            'origin_school.max' => 'Nama sekolah asal maksimal 150 karakter.',
            'address.max' => 'Alamat maksimal 2000 karakter.',
            'guardian_name.required' => 'Nama orang tua atau wali wajib diisi.',
            'guardian_name.min' => 'Nama orang tua atau wali minimal 3 karakter.',
            'guardian_name.max' => 'Nama orang tua atau wali maksimal 150 karakter.',
            'guardian_name.regex' => 'Nama orang tua atau wali hanya boleh berisi huruf, spasi, titik, apostrof, dan tanda hubung.',
            'guardian_relation.required' => 'Hubungan dengan calon siswa wajib dipilih.',
            'guardian_relation.in' => 'Hubungan yang dipilih tidak tersedia.',
            'guardian_phone.required' => 'Nomor WhatsApp orang tua atau wali wajib diisi.',
            'guardian_phone.max' => 'Nomor WhatsApp maksimal 20 karakter.',
            'email.email' => 'Format email tidak valid. Contoh: nama@gmail.com.',
            'email.max' => 'Email maksimal 150 karakter.',
            'consent.accepted' => 'Persetujuan orang tua atau wali wajib diberikan untuk melanjutkan.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'name' => 'nama calon siswa',
            'birth_date' => 'tanggal lahir',
            'gender' => 'jenis kelamin',
            'nisn' => 'NIS/NISN',
            'origin_school' => 'nama sekolah asal',
            'address' => 'alamat',
            'guardian_name' => 'nama orang tua atau wali',
            'guardian_relation' => 'hubungan',
            'guardian_phone' => 'nomor WhatsApp',
            'email' => 'email',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => $this->collapseWhitespace($this->input('name')),
            'nisn' => preg_replace('/\s+/', '', (string) $this->input('nisn', '')),
            'origin_school' => $this->collapseWhitespace($this->input('origin_school')),
            'guardian_name' => $this->collapseWhitespace($this->input('guardian_name')),
            'guardian_phone' => preg_replace('/[\s.\-()]+/', '', trim((string) $this->input('guardian_phone', ''))),
            'email' => EmailNormalizer::normalize($this->input('email')),
        ]);
    }

    /**
     * Returns the validated data with the guardian phone normalized to E.164.
     */
    public function validated($key = null, $default = null): mixed
    {
        $data = parent::validated();
        $data['guardian_phone'] = app(PhoneNumberNormalizer::class)->normalize((string) $data['guardian_phone'], 'ID');

        return $key === null ? $data : data_get($data, $key, $default);
    }

    private function collapseWhitespace(mixed $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', (string) $value));
    }
}

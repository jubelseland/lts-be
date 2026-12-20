<?php

namespace App\Services;

use App\Models\Notification as DatabaseNotification;
use App\Models\UserPushToken;
use Google\Auth\ApplicationDefaultCredentials;
use Google\Auth\Credentials\ServiceAccountCredentials;
use Google\Auth\FetchAuthTokenInterface;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use Illuminate\Support\Str;
use Kreait\Firebase\Contract\Messaging;
use Kreait\Firebase\Exception\Messaging\InvalidArgument;
use Kreait\Firebase\Exception\Messaging\InvalidMessage;
use Kreait\Firebase\Exception\Messaging\NotFound;
use Kreait\Firebase\Exception\Messaging\SenderIdMismatch;
use Kreait\Firebase\Factory;
use Kreait\Firebase\Messaging\CloudMessage;
use RuntimeException;

class FirebaseMessagingService
{
    public function __construct(
        private readonly NotificationDestinationResolver $destinations,
        private readonly ?ClientInterface $httpClient = null,
        private readonly ?FetchAuthTokenInterface $authCredentials = null,
    ) {}

    public function send(DatabaseNotification $notification, UserPushToken $registration): void
    {
        if (! config('services.firebase.enabled')) {
            return;
        }

        $data = [
            'notification_id' => (string) $notification->getKey(),
            'type' => (string) $notification->type,
            'title' => (string) ($notification->title_id ?? 'Notifikasi'),
            'body' => $this->safeBody($notification),
            'client_type' => (string) $registration->client_type,
        ];

        if ($notification->source_type !== null) {
            $data['source_type'] = (string) $notification->source_type;
        }

        if ($notification->source_id !== null) {
            $data['source_id'] = (string) $notification->source_id;
        }

        $notificationData = is_array($notification->data) ? $notification->data : [];

        if (str_starts_with($notification->type, 'student_leave_') && filled($notificationData['reason'] ?? null)) {
            $data['reason'] = Str::limit((string) $notificationData['reason'], 500);
        }

        if ($registration->client_type === UserPushToken::CLIENT_FILAMENT) {
            $destination = $this->destinations->forFilament($notification);

            if ($destination !== null) {
                $data['destination'] = $destination;
            }

            $data['open_url'] = route('notifications.open', ['notification' => $notification->getKey()], absolute: false);
        }

        if (filled($registration->firebase_installation_id)) {
            $this->sendToFirebaseInstallation($registration->firebase_installation_id, $data);

            return;
        }

        if (filled($registration->token)) {
            $this->messaging()->send(
                CloudMessage::new()
                    ->withToken($registration->token)
                    ->withData($data),
            );

            return;
        }

        throw new InvalidArgument('Push registration tidak memiliki identifier Firebase.');
    }

    /**
     * @param  array<string, string>  $data
     */
    public function sendData(string $firebaseInstallationId, array $data): void
    {
        if (! config('services.firebase.enabled')) {
            return;
        }

        $this->sendToFirebaseInstallation($firebaseInstallationId, $data);
    }

    /**
     * FCM answers HTTP 400 both for a bad registration and for a bad payload; only the former may deactivate a device.
     *
     * @param  array<mixed>  $errors  Decoded FCM error response.
     */
    public static function rejectsRegistration(array $errors): bool
    {
        $violatedFields = (array) data_get($errors, 'error.details.*.fieldViolations.*.field', []);

        return array_intersect($violatedFields, ['message.token', 'message.fid']) !== []
            || Str::contains((string) data_get($errors, 'error.message'), 'not a valid FCM registration token', ignoreCase: true);
    }

    /**
     * Send using the FCM HTTP v1 `message.fid` target, which is not exposed by
     * the installed Kreait CloudMessage API.
     *
     * @param  array<string, string>  $data
     */
    private function sendToFirebaseInstallation(string $firebaseInstallationId, array $data): void
    {
        $projectId = config('services.firebase.project_id');

        if (! is_string($projectId) || blank($projectId)) {
            throw new RuntimeException('FIREBASE_PROJECT_ID wajib diisi untuk pengiriman berbasis FID.');
        }

        $accessToken = ($this->authCredentials ?? $this->credentials())->fetchAuthToken()['access_token'] ?? null;

        if (! is_string($accessToken) || blank($accessToken)) {
            throw new RuntimeException('Firebase access token tidak tersedia.');
        }

        $response = ($this->httpClient ?? new Client(['timeout' => 30]))->request(
            'POST',
            'https://fcm.googleapis.com/v1/projects/' . rawurlencode($projectId) . '/messages:send',
            [
                'http_errors' => false,
                'headers' => [
                    'Authorization' => 'Bearer ' . $accessToken,
                    'Content-Type' => 'application/json',
                ],
                'json' => [
                    'message' => [
                        'fid' => $firebaseInstallationId,
                        'data' => $data,
                    ],
                ],
            ],
        );

        $status = $response->getStatusCode();
        $payload = json_decode((string) $response->getBody(), true);
        $error = is_array($payload) && is_array($payload['error'] ?? null) ? $payload['error'] : [];
        $details = is_array($error['details'] ?? null) ? $error['details'] : [];
        $errorCode = collect($details)
            ->filter(fn (mixed $detail): bool => is_array($detail))
            ->map(fn (array $detail): mixed => $detail['errorCode'] ?? null)
            ->filter(fn (mixed $errorCode): bool => is_string($errorCode))
            ->first();

        if ($status >= 200 && $status < 300) {
            return;
        }

        if ($status === 404 || $errorCode === 'UNREGISTERED') {
            throw NotFound::becauseTokenNotFound($firebaseInstallationId, $error);
        }

        if ($errorCode === 'SENDER_ID_MISMATCH') {
            throw (new SenderIdMismatch((string) ($error['message'] ?? 'Firebase sender ID mismatch.')))
                ->withErrors($error);
        }

        if ($status === 400 || $errorCode === 'INVALID_ARGUMENT') {
            throw (new InvalidMessage((string) ($error['message'] ?? 'Firebase FID request tidak valid.')))
                ->withErrors(['error' => $error]);
        }

        throw new RuntimeException((string) ($error['message'] ?? 'Firebase FID request gagal dengan status ' . $status . '.'));
    }

    private function credentials(): FetchAuthTokenInterface
    {
        $credentials = $this->credentialsSource();
        $scope = ['https://www.googleapis.com/auth/firebase.messaging'];

        if (filled($credentials)) {
            if (is_string($credentials) && str_starts_with(trim($credentials), '{')) {
                $credentials = json_decode($credentials, true, flags: JSON_THROW_ON_ERROR);
            }

            return new ServiceAccountCredentials($scope, $credentials);
        }

        return ApplicationDefaultCredentials::getCredentials($scope);
    }

    private function messaging(): Messaging
    {
        $factory = new Factory;
        $projectId = config('services.firebase.project_id');
        $credentials = $this->credentialsSource();

        if (filled($credentials)) {
            $credentials = is_string($credentials) && str_starts_with(trim($credentials), '{')
                ? json_decode($credentials, true, flags: JSON_THROW_ON_ERROR)
                : $credentials;
            $factory = $factory->withServiceAccount($credentials);
        }

        if (filled($projectId)) {
            $factory = $factory->withProjectId((string) $projectId);
        }

        return $factory->createMessaging();
    }

    private function credentialsSource(): mixed
    {
        $credentials = config('services.firebase.credentials');

        if (is_string($credentials) && ! str_starts_with(trim($credentials), '{') && ! is_readable($credentials)) {
            throw new RuntimeException('Firebase service-account credentials are missing or not readable.');
        }

        return $credentials;
    }

    private function safeBody(DatabaseNotification $notification): string
    {
        if (str_starts_with($notification->type, 'finance_')) {
            return 'Ada pembaruan terkait pembayaran.';
        }

        if (str_starts_with($notification->type, 'student_injury_')) {
            return 'Ada pembaruan terkait cedera siswa.';
        }

        if (str_starts_with($notification->type, 'student_leave_') || str_starts_with($notification->type, 'employee_leave_')) {
            $reason = is_array($notification->data) ? $notification->data['reason'] ?? null : null;

            return filled($reason)
                ? Str::limit('Ada pembaruan terkait pengajuan izin. Catatan: ' . $reason, 160)
                : 'Ada pembaruan terkait pengajuan izin.';
        }

        if (str_starts_with($notification->type, 'subscription_payment_')) {
            return 'Ada pembaruan terkait tagihan langganan.';
        }

        if (str_starts_with($notification->type, 'competition_match_')) {
            return 'Ada pembaruan jadwal atau hasil pertandingan.';
        }

        if (str_starts_with($notification->type, 'competition_roster_')) {
            return 'Ada perubahan pada daftar pemain kompetisi.';
        }

        if (str_starts_with($notification->type, 'competition_invoice_') || str_starts_with($notification->type, 'competition_payment_')) {
            return 'Ada pembaruan terkait tagihan kompetisi.';
        }

        if (in_array($notification->type, ['competition_registration_opened', 'competition_category_opened', 'competition_started', 'competition_cancelled', 'competition_entry_qualified', 'competition_entry_podium'], true)) {
            return 'Ada kabar terbaru tentang kompetisi.';
        }

        if (str_starts_with($notification->type, 'competition_')) {
            return 'Ada pembaruan terkait pendaftaran kompetisi.';
        }

        if (str_starts_with($notification->type, 'student_registration_')) {
            return 'Ada pendaftar siswa baru yang menunggu ditinjau.';
        }

        $plainMessage = $this->plainText((string) $notification->message_id);

        return Str::limit($plainMessage !== '' ? $plainMessage : 'Anda memiliki notifikasi baru.', 160);
    }

    /**
     * Rich-text content such as announcements is stored as HTML, but a push body must be plain text.
     */
    private function plainText(string $html): string
    {
        $spaced = preg_replace('/<\s*(br|\/p|\/div|\/li|\/h[1-6]|\/blockquote|\/tr)\b[^>]*>/i', ' ', $html) ?? $html;

        return Str::of(html_entity_decode(strip_tags($spaced), ENT_QUOTES | ENT_HTML5, 'UTF-8'))
            ->replace("\u{00A0}", ' ')
            ->squish()
            ->toString();
    }
}

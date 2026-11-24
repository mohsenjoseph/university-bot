<?php

namespace App\Services;

use App\Models\BotSession;
use Illuminate\Support\Facades\Http;

class BotService
{
    private string $apiUrl;

    public function __construct()
    {
        $this->apiUrl = config('services.bale.api_url') . config('services.bale.token');
    }

    // گرفتن یا ساختن session کاربر
    public function getSession(int $baleId): BotSession
    {
        return BotSession::firstOrCreate(
            ['bale_id' => $baleId],
            ['step' => 'main_menu', 'data' => []]
        );
    }

    // آپدیت کردن step
    public function updateStep(int $baleId, string $step, array $data = []): void
    {
        BotSession::where('bale_id', $baleId)->update([
            'step' => $step,
            'data' => $data,
        ]);
    }

  public function sendMessage(int $chatId, string $text, array $keyboard = []): ?int
{
    $payload = [
        'chat_id' => $chatId,
        'text'    => $text,
    ];

    if (!empty($keyboard)) {
        $payload['reply_markup'] = json_encode([
            'keyboard'        => $keyboard,
            'resize_keyboard' => true,
        ]);
    }

    $response = Http::post("{$this->apiUrl}/sendMessage", $payload);
    return $response->json('result.message_id');
}

public function sendInlineMessage(int $chatId, string $text, array $buttons): ?int
{
    $response = Http::post("{$this->apiUrl}/sendMessage", [
        'chat_id'      => $chatId,
        'text'         => $text,
        'reply_markup' => json_encode([
            'inline_keyboard' => $buttons,
        ]),
    ]);

    return $response->json('result.message_id');
}

    // منوی اصلی
public function sendMainMenu(int $chatId): ?int
{
    return $this->sendMessage($chatId, 'یک گزینه را انتخاب کنید:', [
        [
            ['text' => '📝 ثبت درخواست'],
            ['text' => '📋 درخواست‌های قبلی'],
        ],
        [
            ['text' => '📞 اطلاعات تماس'],
            ['text' => '🌐 ورود به وب سایت'],
        ],
        [
            ['text' => '📊 آمار و اطلاعات'],
        ],
    ]);
}

    public function requestContact(int $chatId): void
{
    Http::post("{$this->apiUrl}/sendMessage", [
        'chat_id' => $chatId,
        'text' => "👋 سلام!\nبه " . config('app.name') . " خوش آمدید.\n\n📱 برای استفاده از ربات، لطفاً شماره موبایل خود را به اشتراک بگذارید:",
        'reply_markup' => json_encode([
            'keyboard' => [
                [
                    [
                        'text'            => '📱 اشتراک‌گذاری شماره موبایل',
                        'request_contact' => true,
                    ]
                ]
            ],
            'resize_keyboard'   => true,
            'one_time_keyboard' => true,
        ]),
    ]);
}

public function findOrCreateUser(int $baleId, string $name, ?string $username): \App\Models\User
{
    return \App\Models\User::firstOrCreate(
        ['bale_id' => $baleId],
        [
            'name'         => $name,
            'email'         => $baleId . '@bale.temp',            
            'password'      => bcrypt(str()->random(32)),
            'bale_username'=> $username,
            'role'         => 'student',
        ]
    );
}

public function deleteMessage(int $chatId, int $messageId): void
{
    Http::post("{$this->apiUrl}/deleteMessage", [
        'chat_id'    => $chatId,
        'message_id' => $messageId,
    ]);
}

/**
 * ارسال فایل (سند) به چت
 *
 * @param int $chatId شناسه چت
 * @param string $filePath مسیر فایل یا file_id
 * @param string $fileName نام نمایشی فایل
 * @return int|null message_id پیام ارسال‌شده
 */
public function sendDocument(int $chatId, string $filePath, string $fileName): ?int
{
    $endpoint = 'sendMessage'; // یا endpoint مخصوص ارسال فایل در API شما
    
    // اگر filePath یک file_id است (مثلاً از بال دریافت شده)
    if (str_starts_with($filePath, 'file_') || is_numeric($filePath)) {
        // استفاده از file_id مستقیم
        $data = [
            'chat_id' => $chatId,
            'document' => $filePath,
            'caption' => $fileName,
        ];
    } else {
        // اگر مسیر فایل روی سرور است
        $fullPath = storage_path($filePath);
        
        if (!file_exists($fullPath)) {
            \Log::error('File not found for sendDocument', [
                'chatId' => $chatId,
                'filePath' => $filePath,
                'fileName' => $fileName,
            ]);
            return null;
        }
        
        // ارسال فایل با cURL یا HTTP client
        return $this->sendFileWithMultipart($chatId, $fullPath, $fileName);
    }
    
    $result = $this->bot->call($endpoint, $data);
    
    return $result['result']['message_id'] ?? null;
}

/**
 * ارسال فایل با multipart/form-data
 */
private function sendFileWithMultipart(int $chatId, string $filePath, string $fileName): ?int
{
    $client = new \GuzzleHttp\Client();
    
    try {
        $response = $client->post($this->getApiUrl() . 'sendDocument', [
            'multipart' => [
                [
                    'name' => 'chat_id',
                    'contents' => (string) $chatId,
                ],
                [
                    'name' => 'document',
                    'contents' => fopen($filePath, 'r'),
                    'filename' => basename($fileName),
                ],
                [
                    'name' => 'caption',
                    'contents' => $fileName,
                ],
            ],
        ]);
        
        $result = json_decode($response->getBody()->getContents(), true);
        
        return $result['result']['message_id'] ?? null;
        
    } catch (\Exception $e) {
        \Log::error('Error sending document', [
            'chatId' => $chatId,
            'filePath' => $filePath,
            'fileName' => $fileName,
            'error' => $e->getMessage(),
        ]);
        
        return null;
    }
}
}
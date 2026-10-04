<?php

namespace Database\Seeders;

use App\Models\Lead;
use App\Models\Product;
use App\Models\TelegramClient;
use Illuminate\Database\Seeder;

/**
 * FAKE Telegram bot activity so the admin pages (Telegram clients, Leads,
 * conversations) can be previewed. LOCAL ONLY — DatabaseSeeder skips it
 * outside APP_ENV=local. Demo rows use telegram_user_id 900000001+ and can be
 * removed with:  php artisan tinker --execute "App\Models\TelegramClient::where('telegram_user_id','>=',900000000)->each->delete(); App\Models\Lead::where('telegram_user_id','>=',900000000)->delete();"
 */
class DemoBotActivitySeeder extends Seeder
{
    public function run(): void
    {
        if (TelegramClient::where('telegram_user_id', '>=', 900000000)->exists()) {
            return;
        }

        $p = fn (string $slug) => Product::where('slug', $slug)->value('id');

        // 1) Registered, consulted, asked for a manager → lead (high interest, rated 5).
        $aziz = $this->client(900000001, 'Aziz', 'Karimov', 'aziz_shop', 'uz', '+998901112233', 2);
        $c = $this->conversation($aziz, 'uz', 2, [
            ['user', "Do'konim uchun skaner kerak"],
            ['assistant', "Albatta! Kassada ishlatasizmi? Faqat oddiy shtrix-kodlar (1D) yoki QR/markirovka (Data Matrix) ham o'qilishi kerakmi?"],
            ['user', "Kassada, Asl belgisi markirovkasi ham bor"],
            ['assistant', "Markirovka uchun 2D skaner kerak. Kassaga simli 2D modelni tavsiya qilaman: Winson WNI-9610 — QR va shikastlangan kodlarni ham ishonchli o'qiydi."],
            ['user', 'Narxi qancha? 3 dona kerak'],
            ['assistant', "Narxni menejer aytadi. «✅ Suhbatni yakunlash» tugmasini bosing — menejer bog'lanadi."],
        ], [
            'end_reason' => 'client', 'interest' => 'high', 'rating' => 5, 'wants_contact' => true,
            'summary' => "Магазин, касса, нужна работа с маркировкой Asl belgisi (Data Matrix). Рекомендован проводной 2D WNI-9610. Интересует цена на 3 шт. Следующий шаг: отправить КП.",
        ]);
        $lead = Lead::create([
            'source' => 'bot', 'telegram_client_id' => $aziz->id, 'name' => 'Aziz Karimov', 'phone' => $aziz->phone,
            'message' => '[high] '.$c->summary, 'telegram_user_id' => $aziz->telegram_user_id, 'telegram_username' => $aziz->username,
            'locale' => 'uz', 'status' => 'new', 'created_at' => now()->subDays(2), 'updated_at' => now()->subDays(2),
        ]);
        $c->update(['lead_id' => $lead->id]);

        // 2) Warehouse, went silent → closed by inactivity, hot.
        $olga = $this->client(900000002, 'Ольга', 'Смирнова', 'olga_sklad', 'ru', '+998935554433', 1);
        $this->conversation($olga, 'ru', 1, [
            ['user', 'Нужен беспроводной сканер для склада, пыльно, иногда роняют'],
            ['assistant', 'Для склада с пылью и падениями подойдёт защищённый беспроводной Winson ST10-71 (Bluetooth, база подзарядки). Какие коды сканируете — только обычные или ещё QR?'],
            ['user', 'И QR тоже. Сколько стоит 10 штук?'],
            ['assistant', 'ST10-71 читает и QR. Цену на 10 шт подскажет менеджер — нажмите «✅ Завершить разговор», и он свяжется с вами.'],
        ], [
            'end_reason' => 'timeout', 'interest' => 'high',
            'summary' => 'Склад, пыль и падения, нужны 1D и QR. Рекомендован ST10-71 (Bluetooth). Спрашивала цену на 10 шт, связь не запросила — позвонить.',
        ]);

        // 3) Setup question, didn't want contact, rated 4.
        $bek = $this->client(900000003, 'Bekzod', null, null, 'uz', '+998977778899', 0);
        $this->conversation($bek, 'uz', 0, [
            ['user', "Skaner kod o'rniga ruscha harflar chiqaryapti"],
            ['assistant', "Bu klaviatura tili bilan bog'liq: kompyuterda ingliz (lotin) tilini yoqing yoki skanerda klaviatura tilini sozlang. Qaysi modelingiz bor?"],
            ['user', 'Rahmat, til almashtirdim, ishladi'],
        ], ['end_reason' => 'client', 'interest' => 'low', 'rating' => 4, 'wants_contact' => false,
            'summary' => 'Проблема с раскладкой (кириллица вместо кода) — решено переключением языка. Покупать не планирует.']);

        // 4) Started, never shared the phone (not registered).
        $this->client(900000004, 'Javlon', null, 'javlon_t', 'uz', null, 0);

        // 5) A Mini App lead (price request from a product page).
        $dilnoza = $this->client(900000005, 'Dilnoza', 'Yusupova', 'dilnoza_pharm', 'ru', '+998946667788', 3);
        Lead::create([
            'source' => 'telegram', 'product_id' => $p('wai-6770'), 'telegram_client_id' => $dilnoza->id,
            'name' => 'Dilnoza Yusupova', 'phone' => $dilnoza->phone, 'message' => 'Аптека, 2 кассы, нужна маркировка. Нужен счёт на перечисление.',
            'telegram_user_id' => $dilnoza->telegram_user_id, 'telegram_username' => $dilnoza->username, 'locale' => 'ru',
            'status' => 'in_progress', 'created_at' => now()->subDays(3), 'updated_at' => now()->subDay(),
        ]);
    }

    private function client(int $id, string $first, ?string $last, ?string $username, string $lang, ?string $phone, int $daysAgo): TelegramClient
    {
        return TelegramClient::create([
            'telegram_user_id' => $id, 'chat_id' => $id, 'first_name' => $first, 'last_name' => $last,
            'username' => $username, 'language_code' => $lang, 'phone' => $phone,
            'registered_at' => $phone ? now()->subDays($daysAgo)->subHour() : null,
            'last_seen_at' => now()->subDays($daysAgo),
        ]);
    }

    private function conversation(TelegramClient $client, string $locale, int $daysAgo, array $messages, array $attrs)
    {
        $start = now()->subDays($daysAgo)->subMinutes(count($messages) * 2 + 5);
        $conversation = $client->conversations()->create([
            'locale' => $locale, 'started_at' => $start,
            'last_message_at' => $start->copy()->addMinutes(count($messages) * 2),
            'ended_at' => $start->copy()->addMinutes(count($messages) * 2 + ($attrs['end_reason'] === 'timeout' ? 31 : 1)),
        ] + $attrs);

        foreach ($messages as $i => [$role, $text]) {
            $m = $conversation->messages()->create(['telegram_client_id' => $client->id, 'role' => $role, 'text' => $text]);
            $m->forceFill(['created_at' => $start->copy()->addMinutes($i * 2)])->save();
        }

        return $conversation;
    }
}

<?php

namespace Database\Seeders;

use App\Models\BotKnowledge;
use App\Models\Product;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * Starter knowledge for the Telegram AI assistant (/admin → Chatbot training).
 *
 * - FAQ facts that are generally true for barcode scanners: ACTIVE.
 * - Setting guides with realistic steps but PLACEHOLDER barcode images
 *   (watermarked "SAMPLE"): INACTIVE. Programming barcodes differ per model —
 *   replace the images with the real ones from the Winson manual, then
 *   activate. Never ship invented programming barcodes to clients.
 * - Company-specific FAQ (warranty, delivery…): INACTIVE templates with
 *   [fill in] blanks — the real terms are the owner's to write.
 *
 * Idempotent (keyed by title_ru); existing admin edits to an entry are kept.
 */
class BotKnowledgeSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->faqs() as $i => $faq) {
            $this->upsert($faq + ['kind' => 'faq', 'sort_order' => $i]);
        }

        foreach ($this->guides() as $i => $guide) {
            $this->upsert($guide + ['kind' => 'guide', 'sort_order' => 100 + $i, 'is_active' => false]);
        }
    }

    private function upsert(array $data): void
    {
        $models = $data['models'] ?? null;
        $images = $data['images'] ?? [];
        unset($data['models'], $data['images']);

        $item = BotKnowledge::firstOrNew(['title_ru' => $data['title_ru']]);
        if ($item->exists) {
            return; // never overwrite what an admin already edited
        }

        $item->fill($data + ['applies_to_all' => $models === null, 'is_active' => $data['is_active'] ?? true])->save();

        if ($models) {
            $item->products()->sync(Product::whereIn('slug', $models)->pluck('id'));
        }

        foreach ($images as $n => [$label, $captionUz, $captionRu]) {
            $item->images()->create([
                'path' => $this->placeholderImage($item->id, $n, $label),
                'caption_uz' => $captionUz,
                'caption_ru' => $captionRu,
                'sort_order' => $n,
            ]);
        }
    }

    /** A clearly fake "barcode" with a SAMPLE watermark — so nobody mistakes it for a real one. */
    private function placeholderImage(int $id, int $n, string $label): string
    {
        $path = "bot-knowledge/samples/{$id}-{$n}.png";
        if (Storage::disk('public')->exists($path)) {
            return $path;
        }

        $w = 640;
        $h = 220;
        $im = imagecreatetruecolor($w, $h);
        $white = imagecolorallocate($im, 255, 255, 255);
        $black = imagecolorallocate($im, 30, 30, 30);
        $red = imagecolorallocate($im, 210, 40, 40);
        $grey = imagecolorallocate($im, 120, 120, 120);
        imagefill($im, 0, 0, $white);
        imagerectangle($im, 0, 0, $w - 1, $h - 1, $grey);

        mt_srand(crc32($label));
        for ($x = 60; $x < $w - 60;) {
            $bar = mt_rand(1, 4);
            imagefilledrectangle($im, $x, 40, $x + $bar, 140, $black);
            $x += $bar + mt_rand(2, 5);
        }

        imagestring($im, 5, 60, 150, strtoupper($label), $black);
        imagestring($im, 3, 60, 175, 'NAMUNA / SAMPLE - replace with the barcode from the Winson manual', $red);
        imagestring($im, 5, 20, 12, 'SAMPLE', $red);
        imagestring($im, 5, $w - 80, 12, 'SAMPLE', $red);
        imagesetthickness($im, 3);
        imageline($im, 40, 30, $w - 40, 150, $red);

        ob_start();
        imagepng($im);
        Storage::disk('public')->put($path, ob_get_clean());

        return $path;
    }

    private function faqs(): array
    {
        return [
            [
                'title_uz' => 'Skaner klaviatura kabi ishlaydi (drayver shart emas)',
                'title_ru' => 'Сканер работает как клавиатура (драйвер не нужен)',
                'content_uz' => "USB skanerlar odatda USB-HID (klaviatura) rejimida ishlaydi: kompyuterga ulanadi va o'qilgan kodni kursor turgan joyga xuddi klaviaturadan terilgandek yozadi. Windows, macOS, Linux va Android'da maxsus drayver kerak emas. Dastur kodni COM-port orqali kutsa, skaner USB-COM (virtual COM) rejimiga o'tkaziladi.",
                'content_ru' => "USB-сканеры обычно работают в режиме USB-HID (клавиатура): подключаются к компьютеру и вводят считанный код туда, где стоит курсор, как будто его напечатали на клавиатуре. В Windows, macOS, Linux и Android отдельный драйвер не нужен. Если программа ждёт код через COM-порт, сканер переводят в режим USB-COM (виртуальный COM).",
                'keywords' => "drayver kerakmi\nскачать драйвер\nкак подключить сканер к компьютеру\nskanerni kompyuterga ulash",
            ],
            [
                'title_uz' => '1D lazer skaner QR kod va telefon ekranini o\'qimaydi',
                'title_ru' => '1D лазерный сканер не читает QR и экран телефона',
                'content_uz' => "Lazer va CCD (chiziqli) skanerlar faqat oddiy 1D shtrix-kodlarni (EAN, UPC, Code 128…) o'qiydi. QR, Data Matrix, PDF417 kabi 2D kodlar va telefon/monitor ekranidagi kodlar uchun 2D imijer (CMOS) skaner kerak. Mijozga QR yoki ekrandan o'qish kerak bo'lsa, 2D modellarni tavsiya qiling.",
                'content_ru' => "Лазерные и CCD (линейные) сканеры читают только обычные 1D штрих-коды (EAN, UPC, Code 128…). Для 2D-кодов (QR, Data Matrix, PDF417) и кодов с экрана телефона/монитора нужен 2D-имиджер (CMOS). Если клиенту нужно читать QR или экран — рекомендуйте 2D-модели.",
                'keywords' => "QR o'qimayapti\nне читает QR\nтелефондан o'qimaydi\nне читает с экрана телефона",
            ],
            [
                'title_uz' => 'Kod o\'rniga g\'alati belgilar chiqadi (klaviatura tili)',
                'title_ru' => 'Вместо кода появляются странные символы (раскладка)',
                'content_uz' => "Skaner klaviatura kabi ishlagani uchun, kompyuterda rus (kirill) tili yoqilgan bo'lsa, kod o'rniga «ЙЦУКЕН» kabi harflar chiqishi mumkin. Yechim: kompyuterda ingliz (lotin) klaviatura tilini yoqing yoki skanerda klaviatura tili/«Universal keyboard» sozlamasini o'rnating (model qo'llanmasidagi kod orqali).",
                'content_ru' => "Так как сканер работает как клавиатура, при включённой русской раскладке вместо кода могут появляться буквы вроде «ЙЦУКЕН». Решение: включить английскую (латинскую) раскладку на компьютере или задать в сканере язык клавиатуры / «Universal keyboard» (кодом из руководства модели).",
                'keywords' => "noto'g'ri belgilar chiqyapti\nkirill harflar chiqadi\nсканер пишет русские буквы\nкракозябры вместо штрих-кода",
            ],
            [
                'title_uz' => '«Asl belgisi» raqamli markirovkasi uchun 2D skaner',
                'title_ru' => 'Для маркировки «Asl belgisi» нужен 2D-сканер',
                'content_uz' => "O'zbekistondagi «Asl belgisi» majburiy raqamli markirovka tizimi Data Matrix (2D) kodlaridan foydalanadi. Ularni o'qish uchun 2D imijer skaner kerak — 1D lazer skaner bu kodlarni o'qiy olmaydi. Dorixona, tamaki, ichimliklar va boshqa markirovkalangan tovarlar bilan ishlaydiganlarga 2D modellarni tavsiya qiling.",
                'content_ru' => "Обязательная цифровая маркировка «Asl belgisi» в Узбекистане использует коды Data Matrix (2D). Для их чтения нужен 2D-имиджер — лазерный 1D-сканер их не читает. Тем, кто работает с маркированными товарами (аптеки, табак, напитки и др.), рекомендуйте 2D-модели.",
                'keywords' => "asl belgisi\nmarkirovka\nмаркировка data matrix\nдля аптеки маркировка",
            ],
            [
                'title_uz' => '1C, POS va boshqa dasturlar bilan moslik',
                'title_ru' => 'Совместимость с 1С, POS и другими программами',
                'content_uz' => "USB-HID rejimidagi skaner klaviatura kiritishini qabul qiladigan har qanday dastur bilan ishlaydi: 1C, iiko, POS-kassalar, Excel, veb-saytlar. Odatda kod oxiriga Enter qo'shish kerak bo'ladi — buni skaner sozlamalarida yoqish mumkin. Dastur COM-port talab qilsa, USB-COM rejimidan foydalaniladi.",
                'content_ru' => "Сканер в режиме USB-HID работает с любой программой, принимающей ввод с клавиатуры: 1С, iiko, POS-кассы, Excel, сайты. Обычно нужно, чтобы после кода нажимался Enter — это включается в настройках сканера. Если программа требует COM-порт — используется режим USB-COM.",
                'keywords' => "1C bilan ishlaydimi\nработает с 1С\niiko\nкасса программа совместимость",
            ],
            [
                'title_uz' => 'Kafolat va servis',
                'title_ru' => 'Гарантия и сервис',
                'content_uz' => "[TO'LDIRING: kafolat muddati, servis markazi manzili, ta'mirlash tartibi.]",
                'content_ru' => '[ЗАПОЛНИТЕ: срок гарантии, адрес сервисного центра, порядок ремонта.]',
                'keywords' => "kafolat qancha\nгарантия сколько\nремонт сканера\ntaʼmirlash",
                'is_active' => false,
            ],
            [
                'title_uz' => 'Yetkazib berish va to\'lov',
                'title_ru' => 'Доставка и оплата',
                'content_uz' => "[TO'LDIRING: yetkazib berish hududlari va muddatlari, to'lov usullari (naqd, o'tkazma, karta), hisob-faktura.]",
                'content_ru' => '[ЗАПОЛНИТЕ: регионы и сроки доставки, способы оплаты (наличные, перечисление, карта), счёт-фактура.]',
                'keywords' => "yetkazib berish bormi\nдоставка по регионам\nоплата перечислением\nto'lov",
                'is_active' => false,
            ],
        ];
    }

    private function guides(): array
    {
        $setup = ['Enter setup', 'Sozlashni boshlash', 'Начать настройку'];
        $save = ['Exit setup / save', 'Saqlash va chiqish', 'Сохранить и выйти'];

        return [
            [
                'title_uz' => '2D kodlarni (QR, Data Matrix) yoqish',
                'title_ru' => 'Включить 2D-коды (QR, Data Matrix)',
                'content_uz' => "1. Quyidagi «Sozlashni boshlash» kodini skanerlang.\n2. «2D kodlarni yoqish» kodini skanerlang.\n3. «Saqlash va chiqish» kodini skanerlang.\n4. Tekshirish: biror QR kodni skanerlang — matn ekranda chiqishi kerak.",
                'content_ru' => "1. Отсканируйте код «Начать настройку».\n2. Отсканируйте код «Включить 2D-коды».\n3. Отсканируйте код «Сохранить и выйти».\n4. Проверка: отсканируйте любой QR-код — текст должен появиться на экране.",
                'keywords' => "2D ni qanday yoqaman\nQR o'qimayapti\nвключить 2D\nне читает QR код\nData Matrix yoqish",
                'models' => ['wni-9610', 'st10-71', 'st10-70-ip65', 'wai-6770', 'wai-6780', 'wgi-3220', 'z2-670', 'z4p-520', 'wdi3038'],
                'images' => [$setup, ['Enable 2D', '2D kodlarni yoqish', 'Включить 2D'], $save],
            ],
            [
                'title_uz' => '1D kodlarni o\'chirish (faqat 2D o\'qish)',
                'title_ru' => 'Отключить 1D-коды (читать только 2D)',
                'content_uz' => "Ba'zan faqat QR/Data Matrix o'qilishi kerak (masalan, markirovkada qadoqdagi oddiy shtrix-kod xalaqit beradi).\n1. «Sozlashni boshlash» kodini skanerlang.\n2. «1D kodlarni o'chirish» kodini skanerlang.\n3. «Saqlash va chiqish» kodini skanerlang.\nQaytarish uchun xuddi shu tartibda «1D kodlarni yoqish» kodidan foydalaning.",
                'content_ru' => "Иногда нужно читать только QR/Data Matrix (например, при маркировке мешает обычный штрих-код на упаковке).\n1. Отсканируйте «Начать настройку».\n2. Отсканируйте «Отключить 1D-коды».\n3. Отсканируйте «Сохранить и выйти».\nЧтобы вернуть, тем же порядком используйте код «Включить 1D-коды».",
                'keywords' => "1D ni o'chirish\nfaqat QR o'qisin\nотключить 1D\nчитать только Data Matrix",
                'models' => ['wni-9610', 'st10-71', 'st10-70-ip65', 'wai-6770', 'wai-6780', 'wgi-3220'],
                'images' => [$setup, ['Disable 1D', "1D kodlarni o'chirish", 'Отключить 1D'], $save],
            ],
            [
                'title_uz' => 'Koddan keyin Enter (CR) qo\'shish',
                'title_ru' => 'Добавить Enter (CR) после кода',
                'content_uz' => "Kassa yoki 1C da kod skanerlangach avtomatik tasdiqlanishi uchun skaner kod oxiriga Enter qo'shishi kerak.\n1. «Sozlashni boshlash» kodini skanerlang.\n2. «Suffiks: CR (Enter)» kodini skanerlang.\n3. «Saqlash va chiqish» kodini skanerlang.",
                'content_ru' => "Чтобы в кассе или 1С код подтверждался автоматически, сканер должен добавлять Enter после кода.\n1. Отсканируйте «Начать настройку».\n2. Отсканируйте «Суффикс: CR (Enter)».\n3. Отсканируйте «Сохранить и выйти».",
                'keywords' => "Enter bosilmayapti\nkoddan keyin enter\nне нажимает Enter после сканирования\nдобавить суффикс",
                'images' => [$setup, ['Suffix CR (Enter)', 'Suffiks: CR (Enter)', 'Суффикс: CR (Enter)'], $save],
            ],
            [
                'title_uz' => 'USB-HID ↔ USB-COM rejimini almashtirish',
                'title_ru' => 'Переключить режим USB-HID ↔ USB-COM',
                'content_uz' => "USB-HID — klaviatura rejimi (ko'p dasturlar uchun). USB-COM — virtual COM-port (dastur COM-portni kutsa).\n1. «Sozlashni boshlash» kodini skanerlang.\n2. Kerakli rejim kodini skanerlang: «USB-HID» yoki «USB-COM».\n3. «Saqlash va chiqish» kodini skanerlang.\n4. USB-COM uchun Windows'da virtual COM drayverini o'rnatish kerak bo'lishi mumkin.",
                'content_ru' => "USB-HID — режим клавиатуры (для большинства программ). USB-COM — виртуальный COM-порт (если программа ждёт COM-порт).\n1. Отсканируйте «Начать настройку».\n2. Отсканируйте код нужного режима: «USB-HID» или «USB-COM».\n3. Отсканируйте «Сохранить и выйти».\n4. Для USB-COM в Windows может понадобиться драйвер виртуального COM-порта.",
                'keywords' => "COM port rejimi\nusb com qilish\nперевести в режим COM\nвиртуальный COM порт",
                'images' => [$setup, ['USB-HID', 'USB-HID (klaviatura)', 'USB-HID (клавиатура)'], ['USB-COM', 'USB-COM (virtual COM)', 'USB-COM (виртуальный COM)'], $save],
            ],
            [
                'title_uz' => 'Zavod sozlamalariga qaytarish',
                'title_ru' => 'Сброс к заводским настройкам',
                'content_uz' => "Skaner g'alati ishlasa yoki sozlamalar chalkashib ketsa:\n1. «Zavod sozlamalari» kodini skanerlang.\n2. Skaner signal berib qayta ishga tushadi.\nDiqqat: barcha shaxsiy sozlamalar (suffiks, rejim) o'chadi — keyin ularni qaytadan sozlang.",
                'content_ru' => "Если сканер ведёт себя странно или настройки запутались:\n1. Отсканируйте код «Заводские настройки».\n2. Сканер подаст сигнал и перезапустится.\nВнимание: все пользовательские настройки (суффикс, режим) сбросятся — затем настройте их заново.",
                'keywords' => "zavod sozlamalari\nsbros qilish\nсброс настроек сканера\nвернуть заводские",
                'images' => [['Factory defaults', 'Zavod sozlamalari', 'Заводские настройки']],
            ],
            [
                'title_uz' => 'Ovozli signalni o\'chirish yoki pasaytirish',
                'title_ru' => 'Выключить или убавить звук',
                'content_uz' => "1. «Sozlashni boshlash» kodini skanerlang.\n2. Kerakli kodni skanerlang: «Ovoz o'chiq», «Ovoz past» yoki «Ovoz baland».\n3. «Saqlash va chiqish» kodini skanerlang.",
                'content_ru' => "1. Отсканируйте «Начать настройку».\n2. Отсканируйте нужный код: «Звук выкл», «Звук тихий» или «Звук громкий».\n3. Отсканируйте «Сохранить и выйти».",
                'keywords' => "ovozni o'chirish\nbeep o'chirish\nвыключить звук сканера\nсделать тише",
                'images' => [$setup, ['Beep off', "Ovoz o'chiq", 'Звук выкл'], ['Beep low', 'Ovoz past', 'Звук тихий'], $save],
            ],
            [
                'title_uz' => 'Avtomatik skanerlash rejimi (tugmasiz)',
                'title_ru' => 'Режим автоматического сканирования (без кнопки)',
                'content_uz' => "Stol usti yoki stendda ishlatganda skaner kod yaqinlashtirilishi bilan o'zi o'qishi uchun:\n1. «Sozlashni boshlash» kodini skanerlang.\n2. «Avto-skanerlash (presentation)» kodini skanerlang.\n3. «Saqlash va chiqish» kodini skanerlang.\nOddiy tugma rejimiga qaytish: «Tugma rejimi (trigger)» kodi.",
                'content_ru' => "Чтобы на подставке или столе сканер считывал код сам, как только его поднесли:\n1. Отсканируйте «Начать настройку».\n2. Отсканируйте «Автосканирование (presentation)».\n3. Отсканируйте «Сохранить и выйти».\nВозврат к обычному режиму — код «Режим по кнопке (trigger)».",
                'keywords' => "tugmasiz o'qisin\navtomatik skanerlash\nавтоматическое сканирование\nсканировать без кнопки",
                'models' => ['wni-9610', 'wnl-7000g', 'st10-71', 'st10-70-ip65', 'wai-6770', 'wai-6780'],
                'images' => [$setup, ['Auto-sense mode', 'Avto-skanerlash', 'Автосканирование'], ['Trigger mode', 'Tugma rejimi', 'Режим по кнопке'], $save],
            ],
            [
                'title_uz' => 'Bluetooth orqali ulash (simsiz modellar)',
                'title_ru' => 'Подключение по Bluetooth (беспроводные модели)',
                'content_uz' => "1. Skanerni zaryadlang va yoqing.\n2. «Bluetooth HID ulash» kodini skanerlang — skaner ulanish rejimiga o'tadi (indikator miltillaydi).\n3. Kompyuter/telefonda Bluetooth sozlamalarini oching va ro'yxatdan skanerni tanlang.\n4. Ulangach skaner signal beradi. Tekshirish uchun bloknotda biror kodni skanerlang.",
                'content_ru' => "1. Зарядите и включите сканер.\n2. Отсканируйте код «Подключение Bluetooth HID» — сканер перейдёт в режим сопряжения (индикатор мигает).\n3. Откройте настройки Bluetooth на компьютере/телефоне и выберите сканер в списке.\n4. После подключения сканер подаст сигнал. Для проверки отсканируйте код в блокноте.",
                'keywords' => "bluetooth ulash\ntelefonga ulash\nподключить по bluetooth\nсопряжение сканера с телефоном",
                'models' => ['st10-71', 'wnl-7000g'],
                'images' => [['Bluetooth HID pairing', 'Bluetooth HID ulash', 'Подключение Bluetooth HID']],
            ],
        ];
    }
}

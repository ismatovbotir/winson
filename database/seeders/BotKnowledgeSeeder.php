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
            // ── Troubleshooting: generic, true for any keyboard-emulating scanner ──
            [
                'title_uz' => 'Skaner ishlayaptimi — bloknotda tekshirish',
                'title_ru' => 'Как проверить, что сканер исправен (тест в Блокноте)',
                'content_uz' => "Muammo skanerdami yoki dasturdami — buni bilishning eng oson yo'li: Bloknot (Notepad) yoki Word'ni oching, kursorni qo'ying va biror shtrix-kodni skanerlang. Kod matn bo'lib chiqsa — skaner ishlayapti, muammo dastur sozlamalarida (kursor kerakli maydonda emas, dastur COM-portni kutadi va h.k.). Chiqmasa — kabel, USB port va skaner rejimini tekshiring.",
                'content_ru' => "Самый простой способ понять, в чём проблема — в сканере или в программе: откройте Блокнот (Notepad) или Word, поставьте курсор и отсканируйте любой штрих-код. Если код появился текстом — сканер исправен, проблема в настройках программы (курсор не в нужном поле, программа ждёт COM-порт и т.п.). Если не появился — проверьте кабель, USB-порт и режим сканера.",
                'keywords' => "skaner ishlamayapti\nсканер не работает\nкак проверить сканер\nskanerni tekshirish",
            ],
            [
                'title_uz' => 'Skaner signal bermaydi yoki kodni o\'qimaydi',
                'title_ru' => 'Сканер не пищит / не считывает код',
                'content_uz' => "Tekshirish tartibi: 1) kabelni boshqa USB portga ulang (USB-hub orqali emas, to'g'ridan-to'g'ri); 2) simsiz modelda batareya zaryadini va ulanishni tekshiring; 3) boshqa, aniq yaxshi kodni (masalan, tovar qadog'idagi EAN) skanerlab ko'ring — bitta kod o'qilmasa, shu kod turi skanerda o'chirilgan yoki kod shikastlangan bo'lishi mumkin; 4) 2D kod (QR, Data Matrix) bo'lsa — skaner 2D ni qo'llab-quvvatlashini tekshiring. Yordam bermasa, zavod sozlamalariga qaytarish yoki menejer bilan bog'lanish.",
                'content_ru' => "Порядок проверки: 1) подключите кабель в другой USB-порт (напрямую, не через хаб); 2) у беспроводной модели проверьте заряд и сопряжение; 3) отсканируйте другой, заведомо хороший код (например, EAN на упаковке товара) — если не читается только один код, этот тип кода может быть выключен в сканере или код повреждён; 4) если это 2D-код (QR, Data Matrix) — убедитесь, что сканер поддерживает 2D. Не помогло — сброс к заводским настройкам или связь с менеджером.",
                'keywords' => "signal bermayapti\nkodni o'qimayapti\nсканер не пищит\nне считывает штрих-код\nне сканирует",
            ],
            [
                'title_uz' => 'Kod o\'qiladi, lekin dasturda chiqmaydi',
                'title_ru' => 'Код считывается (сканер пищит), но в программе ничего нет',
                'content_uz' => "Skaner signal berib, ekranda hech narsa chiqmasa: 1) kursor dasturdagi kerakli maydonda turganini tekshiring; 2) Bloknotda sinab ko'ring; 3) skaner USB-COM rejimida bo'lsa, u klaviatura kabi yozmaydi — dastur COM-portni kutmasa, USB-HID rejimiga o'tkazing; 4) dastur kod oxirida Enter kutayotgan bo'lishi mumkin — skanerda Enter (CR) suffiksini yoqing.",
                'content_ru' => "Если сканер пищит, а на экране ничего нет: 1) проверьте, что курсор стоит в нужном поле программы; 2) проверьте в Блокноте; 3) если сканер в режиме USB-COM, он не печатает как клавиатура — если программа не ждёт COM-порт, переведите его в USB-HID; 4) программа может ждать Enter после кода — включите суффикс Enter (CR) в сканере.",
                'keywords' => "pikillaydi lekin yozmaydi\nсканер пищит но не вводит\nкод не появляется в программе\nне вводит в 1С",
            ],
            [
                'title_uz' => 'Kodning boshidagi 0 yo\'qoladi yoki ortiqcha raqam chiqadi',
                'title_ru' => 'Пропадает первый 0 или появляется лишняя цифра',
                'content_uz' => "Bu nosozlik emas, kod turi sozlamasi. UPC-A kodlari 12 xonali, EAN-13 — 13 xonali: skaner UPC-A ni EAN-13 ga o'zgartirib (boshiga 0 qo'shib) yoki aksincha yuborishi mumkin. Shuningdek, nazorat raqamini (check digit) yuborish yoqilgan/o'chirilgan bo'lishi mumkin. Bular skaner sozlamalarida o'zgartiriladi; dasturdagi bazangiz qaysi formatni kutayotganini aniqlang va kerak bo'lsa menejerga murojaat qiling.",
                'content_ru' => "Это не поломка, а настройка типа кода. UPC-A — 12 цифр, EAN-13 — 13: сканер может передавать UPC-A как EAN-13 (с ведущим 0) или наоборот. Также может быть включена/выключена передача контрольной цифры (check digit). Это меняется в настройках сканера; уточните, какой формат ждёт база в вашей программе, и при необходимости обратитесь к менеджеру.",
                'keywords' => "nol yo'qoladi\nпропадает ноль в начале\nлишняя цифра в штрих-коде\nконтрольная цифра\nUPC EAN",
            ],
            [
                'title_uz' => 'Tarozi (vazn) shtrix-kodlari',
                'title_ru' => 'Весовые штрих-коды',
                'content_uz' => "Tarozida chop etilgan vazn kodlari (odatda 20–29 bilan boshlanadigan EAN-13) oddiy EAN-13 kabi o'qiladi — har qanday 1D yoki 2D skaner ularni o'qiydi. Koddan mahsulot kodi va vaznni ajratishni skaner emas, kassa/hisob dasturi (1C, POS) bajaradi — buni dasturda sozlash kerak.",
                'content_ru' => "Весовые коды, напечатанные на весах (обычно EAN-13, начинающиеся на 20–29), читаются как обычный EAN-13 — их читает любой 1D- или 2D-сканер. Разбор кода на товар и вес делает не сканер, а кассовая/учётная программа (1С, POS) — это настраивается в программе.",
                'keywords' => "tarozi kodi\nvazn shtrix kodi\nвесовой штрих-код\nвесовой товар сканер",
            ],
            [
                'title_uz' => 'Yomon, kichik yoki yaltiroq kodlarni o\'qish',
                'title_ru' => 'Плохие, мелкие или глянцевые коды',
                'content_uz' => "Ezilgan, xira, juda kichik, egri yuzadagi (butilka) yoki yaltiroq plyonka ostidagi kodlarni 2D imijer (CMOS) skanerlar odatda lazerdan yaxshiroq o'qiydi. Juda kichik kodlar uchun yuqori zichlikli (HD) modellar kerak. Maslahat: skanerni kodga qiya burchak ostida tuting — yaltiroq yuzadagi aks xalaqit bermaydi. Aniq model uchun katalogdagi xususiyatlarni ko'ring.",
                'content_ru' => "Мятые, бледные, очень мелкие коды, коды на изогнутой поверхности (бутылки) или под глянцевой плёнкой 2D-имиджеры (CMOS) обычно читают лучше лазерных. Для очень мелких кодов нужны модели высокой плотности (HD). Совет: держите сканер под небольшим углом к коду — блик на глянце не будет мешать. Возможности конкретной модели — в характеристиках каталога.",
                'keywords' => "yomon kodni o'qimaydi\nmayda kod\nплохо читает мятые коды\nмелкий штрих-код\nбликует",
            ],
            [
                'title_uz' => 'Skaner oynasini tozalash va parvarish',
                'title_ru' => 'Чистка окна сканера и уход',
                'content_uz' => "O'qish yomonlashsa, avval skanerlash oynasini tekshiring: chang va yog' dog'lari o'qishni sezilarli yomonlashtiradi. Yumshoq, tuksiz mato bilan arting (kerak bo'lsa, ozgina spirt bilan); abraziv vositalar va erituvchilar ishlatmang. Kabelni egib tortmang. Simsiz modellarni o'z zaryadlovchi/bazasida zaryadlang.",
                'content_ru' => "Если сканер стал читать хуже, сначала проверьте окно сканирования: пыль и жирные следы заметно ухудшают считывание. Протрите мягкой безворсовой тканью (при необходимости слегка смоченной спиртом); не используйте абразивы и растворители. Не тяните и не перегибайте кабель. Беспроводные модели заряжайте на своей подставке/базе.",
                'keywords' => "yomon o'qiy boshladi\nskanerni tozalash\nстал хуже читать\nкак почистить сканер",
            ],
            [
                'title_uz' => 'Skaner modelini qanday bilish mumkin',
                'title_ru' => 'Как узнать модель сканера',
                'content_uz' => "Model nomi va seriya raqami skanerning pastki yoki orqa qismidagi yorliqda (stiker) yozilgan, ba'zan qutida ham bor. Sozlash bo'yicha yordam olish uchun modelni yozing yoki yorliq rasmini yuboring.",
                'content_ru' => "Модель и серийный номер указаны на наклейке снизу или сзади сканера, иногда — на коробке. Чтобы получить инструкцию по настройке, напишите модель или пришлите фото наклейки.",
                'keywords' => "qaysi model\nmodel qayerda yozilgan\nкак узнать модель\nгде написана модель",
            ],
            // ── Choosing equipment ──
            [
                'title_uz' => 'Simli yoki simsiz skaner',
                'title_ru' => 'Проводной или беспроводной сканер',
                'content_uz' => "Simli (USB) — kassada bir joyda ishlash uchun eng oddiy va arzon variant, zaryad kerak emas. Simsiz — katta tovarlar, ombor, savdo zali bo'ylab yurish kerak bo'lsa. Simsiz turlari: Bluetooth (kompyuter, planshet, telefonga to'g'ridan-to'g'ri) va radiobazali (baza kompyuterga USB orqali ulanadi, odatda uzoqroq masofa). Masofa va batareya modelga bog'liq — katalogdagi xususiyatlarni ko'ring.",
                'content_ru' => "Проводной (USB) — самый простой и недорогой вариант для работы на одном месте у кассы, не нужна зарядка. Беспроводной — если нужно сканировать крупный товар, ходить по складу или торговому залу. Виды: Bluetooth (напрямую к компьютеру, планшету, телефону) и с радиобазой (база подключается к компьютеру по USB, обычно дальность больше). Дальность и батарея зависят от модели — смотрите характеристики в каталоге.",
                'keywords' => "simsiz kerakmi\nbluetooth yoki simli\nбеспроводной или проводной\nрадиосканер",
            ],
            [
                'title_uz' => 'Telefon yoki planshetga ulash (Android, iPhone)',
                'title_ru' => 'Подключение к телефону или планшету (Android, iPhone)',
                'content_uz' => "Bluetooth skaner telefon/planshetga Bluetooth klaviatura (HID) sifatida ulanadi va kodni istalgan ilovaga yozadi — Android va iOS (iPhone/iPad) da ishlaydi. Simli USB skanerni Android'ga OTG adapter orqali ulash mumkin (qurilma OTG ni qo'llab-quvvatlashi kerak). Ilovaning o'zi kamera o'rniga klaviatura kiritishini qabul qilishi kerak.",
                'content_ru' => "Bluetooth-сканер подключается к телефону/планшету как Bluetooth-клавиатура (HID) и вводит код в любое приложение — работает на Android и iOS (iPhone/iPad). Проводной USB-сканер можно подключить к Android через OTG-переходник (устройство должно поддерживать OTG). Само приложение должно принимать ввод с клавиатуры, а не только с камеры.",
                'keywords' => "telefonga ulasa bo'ladimi\niphone bilan ishlaydimi\nподключить к телефону\nсканер для планшета android",
            ],
            [
                'title_uz' => 'Skaner yoki ma\'lumot yig\'ish terminali (TSD/PDA)',
                'title_ru' => 'Сканер или терминал сбора данных (ТСД/PDA)',
                'content_uz' => "Oddiy skaner faqat kodni o'qib, kompyuterga uzatadi. Terminal (TSD/PDA) — o'z ekrani va Android tizimiga ega qo'l kompyuteri: inventarizatsiya, omborda qabul/jo'natish, kompyuterdan uzoqda ishlash uchun; unda 1C mobil yoki boshqa ombor ilovalari ishlaydi. Kassa uchun — skaner, ombor va inventarizatsiya uchun — terminal.",
                'content_ru' => "Обычный сканер только считывает код и передаёт его компьютеру. Терминал (ТСД/PDA) — карманный компьютер со своим экраном и Android: для инвентаризации, приёмки/отгрузки на складе, работы вдали от компьютера; на нём работают 1С мобильная и другие складские приложения. Для кассы — сканер, для склада и инвентаризации — терминал.",
                'keywords' => "inventarizatsiya uchun\nTSD nima\nтерминал сбора данных\nдля инвентаризации\nсклад",
            ],
            [
                'title_uz' => 'Kassa uchun stol usti skaner',
                'title_ru' => 'Настольный сканер для кассы',
                'content_uz' => "Ko'p xaridorli kassalarda stol usti (hands-free) skaner qulay: kassir tovarni skanerga yaqinlashtiradi, qo'lga olish shart emas — bu tezroq. Telefon ekranidagi QR (to'lov, chegirma kartalari) uchun 2D model tanlang. Og'ir/katta tovarlar uchun qo'shimcha qo'l skaneri yoki stendli qo'l skaneri ham qulay.",
                'content_ru' => "На кассах с большим потоком покупателей удобен настольный (hands-free) сканер: кассир подносит товар, сканер не нужно брать в руки — это быстрее. Для QR с экрана телефона (оплата, карты лояльности) выбирайте 2D-модель. Для тяжёлого/крупного товара удобен дополнительный ручной сканер или ручной сканер на подставке.",
                'keywords' => "kassa uchun skaner\nsupermarket\nсканер для кассы магазина\nнастольный сканер",
            ],
            [
                'title_uz' => 'Tovarlar uchun shtrix-kod olish (GS1 Uzbekistan)',
                'title_ru' => 'Как получить штрих-коды для своих товаров (GS1 Uzbekistan)',
                'content_uz' => "Do'konlarda sotiladigan tovarlar uchun rasmiy EAN shtrix-kodlari GS1 Uzbekistan tashkiloti orqali olinadi (korxonaga prefiks beriladi). Faqat ichki hisob uchun kodlarni hisob dasturining o'zi (masalan, 1C) yaratishi mumkin. Kodlarni chop etish uchun etiketka printeri kerak; skaner esa ularni o'qiydi.",
                'content_ru' => "Официальные штрих-коды EAN для товаров, продаваемых в магазинах, получают через организацию GS1 Uzbekistan (предприятию выдаётся префикс). Для внутреннего учёта коды может создать сама учётная программа (например, 1С). Для печати кодов нужен принтер этикеток; сканер их только считывает.",
                'keywords' => "shtrix kod olish\nGS1\nкак получить штрих-код для товара\nгде зарегистрировать штрих-код",
            ],
            // ── Marking codes (Asl belgisi, GS1 Data Matrix): generic facts ──
            [
                'title_uz' => 'Markirovka kodidagi GS belgisi nima',
                'title_ru' => 'Что такое символ GS в коде маркировки',
                'content_uz' => "Markirovka kodi (GS1 Data Matrix) bir nechta maydondan iborat: GTIN, seriya raqami, tekshiruv qismi. O'zgaruvchan uzunlikdagi maydonlar orasida ko'rinmas ajratuvchi belgi — GS (ASCII 29) turadi. Skaner klaviatura rejimida ishlaganda GS ko'pincha dasturga yetib bormaydi yoki noto'g'ri belgi bo'lib chiqadi — shunda 1C yoki kassa dasturi kodni «noto'g'ri» deb qabul qiladi. Ko'pchilik 2D skanerlarda GS ni boshqa belgiga almashtirish yoki o'chirish sozlamasi bor; qaysi variant kerakligini dastur (1C, kassa) talabi belgilaydi.",
                'content_ru' => "Код маркировки (GS1 Data Matrix) состоит из нескольких полей: GTIN, серийный номер, проверочная часть. Между полями переменной длины стоит невидимый разделитель — символ GS (ASCII 29). Когда сканер работает как клавиатура, GS часто не доходит до программы или превращается в другой символ — и 1С или кассовая программа считает код «неверным». У большинства 2D-сканеров есть настройка: заменить GS на другой символ или удалить его; какой вариант нужен — определяют требования программы (1С, касса).",
                'keywords' => "GS belgisi\nmarka kodi noto'g'ri\nсимвол GS\nкод маркировки не принимается\nразделитель GS",
            ],
            [
                'title_uz' => 'Markirovka kodining faqat bir qismini yuborish (birinchi N belgi)',
                'title_ru' => 'Передавать только часть кода маркировки (первые N символов)',
                'content_uz' => "Ba'zi dasturlar yoki operatsiyalar markirovka kodining to'liq emas, faqat boshidagi qismini (masalan, GTIN va seriya raqamini, tekshiruv qismisiz) kutadi. Buning uchun skanerda «faqat birinchi N belgini yuborish» sozlamasi qilinadi. N soni qaysi dastur va qaysi tovar guruhi ekaniga bog'liq — uni dastur yo'riqnomasidan yoki dastur sotuvchisidan aniqlang, taxmin qilmang. Mijozdan dastur nomi va kerakli belgilar sonini so'rang.",
                'content_ru' => "Некоторые программы или операции ждут не весь код маркировки, а только его начало (например, GTIN и серийный номер без проверочной части). Для этого в сканере настраивают «передавать только первые N символов». Число N зависит от программы и товарной группы — его нужно уточнить в инструкции программы или у её поставщика, не угадывать. Спросите у клиента название программы и нужное число символов.",
                'keywords' => "faqat 35 belgi\nbirinchi belgilar\nтолько первые 35 символов\nобрезать код маркировки\nдлина кода",
            ],
            [
                'title_uz' => '1C yoki kassa markirovka kodini qabul qilmaydi',
                'title_ru' => '1С или касса не принимает код маркировки',
                'content_uz' => "Tartib: 1) Bloknotda skanerlab ko'ring — kod to'liq chiqyaptimi, qo'shimcha yoki yo'qolgan belgilar bormi; 2) klaviatura tili lotin (ingliz) bo'lsin; 3) skanerda 2D va Data Matrix yoqilganini tekshiring; 4) GS sozlamasi dastur talabiga mosligini tekshiring (almashtirish/o'chirish); 5) dastur faqat kodning bir qismini kutayotgan bo'lsa — «birinchi N belgi» sozlamasi. Mijozdan skaner modeli va dastur nomini so'rang, so'ng tegishli sozlash yo'riqnomasini yuboring.",
                'content_ru' => "Порядок: 1) отсканируйте в Блокноте — приходит ли код целиком, нет ли лишних или пропавших символов; 2) раскладка — английская (латиница); 3) в сканере включены 2D и Data Matrix; 4) настройка GS соответствует требованию программы (замена/удаление); 5) если программа ждёт только часть кода — настройка «первые N символов». Спросите у клиента модель сканера и название программы, затем отправьте подходящую инструкцию по настройке.",
                'keywords' => "1C marka o'qimayapti\nkassa markani qabul qilmaydi\n1С не принимает марку\nкасса не видит код маркировки",
            ],
            [
                'title_uz' => 'Sozlash shtrix-kodlarini qayerdan skanerlash kerak (ekran yoki qog\'oz)',
                'title_ru' => 'Откуда сканировать настроечные коды (экран или бумага)',
                'content_uz' => "2D imijer skanerlar sozlash kodlarini telefon yoki monitor ekranidan o'qiy oladi. 1D lazer skanerlar ekrandan o'qimaydi — ularga kodlarni qog'ozga chop etib skanerlash kerak. Lazer model egalariga sozlash yo'riqnomasini chop etishni maslahat bering.",
                'content_ru' => "2D-имиджеры читают настроечные коды с экрана телефона или монитора. Лазерные 1D-сканеры с экрана не читают — для них коды нужно распечатать на бумаге. Владельцам лазерных моделей советуйте распечатать инструкцию.",
                'keywords' => "ekrandan sozlash\nsozlash kodini o'qimayapti\nне читает настроечный код\nраспечатать коды настройки",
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
            [
                'title_uz' => 'Qayerdan sotib olish va ko\'rish mumkin',
                'title_ru' => 'Где купить и посмотреть вживую',
                'content_uz' => "[TO'LDIRING: hamkor-sotuvchi nomi, do'kon/ofis manzili, ish vaqti, uskunani joyida ko'rish va sinab ko'rish imkoniyati.]",
                'content_ru' => '[ЗАПОЛНИТЕ: название партнёра-продавца, адрес магазина/офиса, часы работы, можно ли посмотреть и протестировать оборудование на месте.]',
                'keywords' => "qayerdan olsa bo'ladi\nmanzil\nгде купить\nадрес магазина\nпосмотреть вживую",
                'is_active' => false,
            ],
            [
                'title_uz' => 'Ulgurji xarid va dilerlar',
                'title_ru' => 'Оптовые закупки и дилерам',
                'content_uz' => "[TO'LDIRING: ulgurji/korporativ xarid shartlari, dilerlik, tijorat taklifi qanday so'raladi.]",
                'content_ru' => '[ЗАПОЛНИТЕ: условия оптовой/корпоративной закупки, дилерство, как запросить коммерческое предложение.]',
                'keywords' => "optom\nulgurji\nоптом\nдилер\nкоммерческое предложение",
                'is_active' => false,
            ],
            [
                'title_uz' => 'Sotib olgandan keyin sozlashda yordam',
                'title_ru' => 'Помощь с настройкой после покупки',
                'content_uz' => "[TO'LDIRING: xariddan keyin ulash/sozlashda yordam berasizmi (masofadan, joyida), bepulmi, kimga murojaat qilish.]",
                'content_ru' => '[ЗАПОЛНИТЕ: помогаете ли с подключением/настройкой после покупки (удалённо, на месте), бесплатно ли, к кому обращаться.]',
                'keywords' => "sozlab berasizmi\nulab berish\nпоможете настроить\nподключение к 1С после покупки",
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
            // ── Marking settings: templates. Codes are MODEL-SPECIFIC — take every barcode
            //    (incl. digits 0–9) from that model's Winson manual, link the models, then activate.
            [
                'title_uz' => 'Markirovka: faqat birinchi N belgini yuborish',
                'title_ru' => 'Маркировка: передавать только первые N символов',
                'content_uz' => "1. «Sozlashni boshlash» kodini skanerlang.\n2. «Data Matrix: ma'lumotni tahrirlash — birinchi N belgi» kodini skanerlang.\n3. N sonining raqamlarini birma-bir skanerlang (masalan, 35 uchun: «3», keyin «5»).\n4. «Saqlash va chiqish» kodini skanerlang.\n5. Tekshirish: Bloknotda markirovka kodini skanerlang — faqat N ta belgi chiqishi kerak.",
                'content_ru' => "1. Отсканируйте «Начать настройку».\n2. Отсканируйте «Data Matrix: редактирование данных — первые N символов».\n3. Отсканируйте цифры числа N по одной (например, для 35: «3», затем «5»).\n4. Отсканируйте «Сохранить и выйти».\n5. Проверка: отсканируйте код маркировки в Блокноте — должно прийти ровно N символов.",
                'keywords' => "faqat 35 belgi\nbirinchi 31 belgi\nтолько первые 35 символов\nобрезать код маркировки",
                'images' => [$setup, ['DM edit: first N chars', 'Birinchi N belgi', 'Первые N символов'], ['Digit 3', 'Raqam 3', 'Цифра 3'], ['Digit 5', 'Raqam 5', 'Цифра 5'], $save],
            ],
            [
                'title_uz' => 'Markirovka: GS belgisini almashtirish',
                'title_ru' => 'Маркировка: заменить символ GS',
                'content_uz' => "Dastur GS o'rniga boshqa belgini kutganda (dastur yo'riqnomasida ko'rsatiladi):\n1. «Sozlashni boshlash» kodini skanerlang.\n2. «GS ni almashtirish» kodini skanerlang.\n3. Kerakli belgining kodini skanerlang.\n4. «Saqlash va chiqish» kodini skanerlang.\n5. Tekshirish: dasturda markirovka kodini skanerlang.",
                'content_ru' => "Когда программа ждёт вместо GS другой символ (указано в инструкции программы):\n1. Отсканируйте «Начать настройку».\n2. Отсканируйте «Заменить GS».\n3. Отсканируйте код нужного символа.\n4. Отсканируйте «Сохранить и выйти».\n5. Проверка: отсканируйте код маркировки в программе.",
                'keywords' => "GS almashtirish\nGS o'rniga\nзаменить GS\nGS на другой символ",
                'images' => [$setup, ['Replace GS', 'GS ni almashtirish', 'Заменить GS'], $save],
            ],
            [
                'title_uz' => 'Markirovka: GS belgisini o\'chirish (bo\'sh qoldirish)',
                'title_ru' => 'Маркировка: удалить символ GS (оставить пусто)',
                'content_uz' => "Dastur GS siz kodni kutganda:\n1. «Sozlashni boshlash» kodini skanerlang.\n2. «GS ni o'chirish» kodini skanerlang.\n3. «Saqlash va chiqish» kodini skanerlang.\nQaytarish: xuddi shu tartibda «GS ni yuborish» kodi.",
                'content_ru' => "Когда программа ждёт код без GS:\n1. Отсканируйте «Начать настройку».\n2. Отсканируйте «Удалить GS».\n3. Отсканируйте «Сохранить и выйти».\nВернуть: тем же порядком код «Передавать GS».",
                'keywords' => "GS o'chirish\nGS siz\nудалить GS\nбез GS",
                'images' => [$setup, ['Delete GS', "GS ni o'chirish", 'Удалить GS'], $save],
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

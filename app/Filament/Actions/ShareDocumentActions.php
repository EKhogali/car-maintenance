<?php

namespace App\Filament\Actions;

use App\Models\MaintenanceRecord;
use App\Models\SharedDocument;
use App\Models\Treasury;
use App\Support\ActivityLogger;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Actions\Action as NotificationAction;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Mail;

/**
 * إرسال فاتورة الزبون أو إيصال (قبض / صرف لمورد / صرف لفني) بواتساب أو بريد إلكتروني، برابط مؤقت يفتح المستند
 * مع طباعة وتحميل PDF. في واتساب يُفتح التطبيق برسالة جاهزة ويضغط المستخدم "إرسال" بنفسه.
 */
class ShareDocumentActions
{
    /** أزرار الإرسال (واتساب/بريد) مخفية مؤقتا */
    public const ENABLED = false;

    /** @param \Closure():array{type:string,id:int,name:?string,phone:?string,email:?string,title:string} $resolve */
    public static function make(\Closure $resolve): array
    {
        // مخفية مؤقتا بقرار المستخدم (ستعود لاحقا): غيّر ENABLED إلى true لإظهارها
        return array_map(fn(Action $a) => $a->hidden(! static::ENABLED), [static::whatsapp($resolve), static::email($resolve)]);
    }

    /** أرقام ليبيا: 09x → 2189x ، و+218 → 218 */
    public static function whatsappNumber(?string $phone): string
    {
        $d = preg_replace('/\D+/', '', (string) $phone);
        if (str_starts_with($d, '00')) {
            $d = substr($d, 2);
        }
        if (str_starts_with($d, '0')) {
            $d = '218' . substr($d, 1);
        }

        return $d;
    }

    protected static function message(array $info, string $url): string
    {
        $who = $info['name'] ? 'السيد/ة ' . $info['name'] . ' المحترم/ة،' : 'السيد/ة المحترم/ة،';

        return $who . "\nنرسل إليكم " . $info['title'] . " من شركة أقساط لبيع السيارات — مركز الصيانة فرع جنزور."
            . "\nيمكنكم فتح المستند وطباعته أو تحميله بصيغة PDF من الرابط التالي:\n" . $url . "\nشكرا لتعاملكم معنا.";
    }

    protected static function whatsapp(\Closure $resolve): Action
    {
        return Action::make('share_whatsapp')
            ->label('إرسال واتساب')
            ->icon('heroicon-o-chat-bubble-left-right')
            ->color('success')
            ->modalHeading('إرسال بواتساب')
            ->modalDescription('يُنشأ رابط مؤقت (30 يوما) للمستند، ثم يُفتح واتساب برسالة جاهزة تضغط فيها "إرسال".')
            ->modalSubmitActionLabel('تجهيز الرسالة')
            ->fillForm(function () use ($resolve) {
                $i = $resolve();

                return ['phone' => $i['phone'], 'name' => $i['name']];
            })
            ->form([
                Forms\Components\TextInput::make('name')->label('اسم المرسَل إليه'),
                Forms\Components\TextInput::make('phone')->label('رقم الواتساب (بمفتاح الدولة أو 09...)')->required(),
            ])
            ->action(function (array $data) use ($resolve) {
                $info = $resolve();
                $doc = SharedDocument::issue($info['type'], $info['id'], 'whatsapp', $data['phone']);
                $info['name'] = $data['name'] ?: $info['name'];
                $text = static::message($info, $doc->url());
                $link = 'https://wa.me/' . static::whatsappNumber($data['phone']) . '?text=' . rawurlencode($text);
                ActivityLogger::log('export', 'تجهيز إرسال واتساب: ' . $info['title'] . ' إلى ' . $data['phone']);

                Notification::make()->title('الرسالة جاهزة')
                    ->body('اضغط الزر لفتح واتساب برسالة جاهزة.')
                    ->success()->persistent()
                    ->actions([NotificationAction::make('open')->label('فتح واتساب')->button()->url($link, shouldOpenInNewTab: true)])
                    ->send();
            });
    }

    protected static function email(\Closure $resolve): Action
    {
        return Action::make('share_email')
            ->label('إرسال بريد')
            ->icon('heroicon-o-envelope')
            ->color('info')
            ->modalHeading('إرسال بالبريد الإلكتروني')
            ->modalDescription('يُرسل بريد فيه رابط مؤقت (30 يوما) يفتح المستند للطباعة أو تحميل PDF.')
            ->modalSubmitActionLabel('إرسال')
            ->fillForm(function () use ($resolve) {
                $i = $resolve();

                return ['email' => $i['email'], 'name' => $i['name'], 'subject' => $i['title'] . ' — أقساط لبيع السيارات'];
            })
            ->form([
                Forms\Components\TextInput::make('name')->label('اسم المرسَل إليه'),
                Forms\Components\TextInput::make('email')->label('البريد الإلكتروني')->email()->required(),
                Forms\Components\TextInput::make('subject')->label('العنوان')->required(),
            ])
            ->action(function (array $data) use ($resolve) {
                $info = $resolve();
                $info['name'] = $data['name'] ?: $info['name'];
                $doc = SharedDocument::issue($info['type'], $info['id'], 'email', $data['email']);
                $body = static::message($info, $doc->url());
                $from = config('mail.from.address');
                if (! $from || str_contains($from, 'example.com')) {
                    $from = 'info@databi.ly';
                }
                try {
                    Mail::raw($body, function ($m) use ($data, $from) {
                        $m->from($from, 'أقساط لبيع السيارات')->to($data['email'])->subject($data['subject']);
                    });
                } catch (\Throwable $e) {
                    report($e);
                    Notification::make()->title('تعذّر إرسال البريد')->body('تحقق من إعدادات البريد في الخادم: ' . mb_substr($e->getMessage(), 0, 150))->danger()->send();

                    return;
                }
                ActivityLogger::log('export', 'إرسال بريد: ' . $info['title'] . ' إلى ' . $data['email']);
                Notification::make()->title('أُرسل البريد إلى ' . $data['email'])->success()->send();
            });
    }

    /** وصف مرسَل إليه لفاتورة الزبون */
    public static function invoiceInfo(MaintenanceRecord $order): array
    {
        $c = $order->car?->customer;

        return ['type' => 'invoice', 'id' => $order->id, 'name' => $c?->name, 'phone' => $c?->phone, 'email' => $c?->email,
            'title' => 'فاتورة الصيانة رقم ' . $order->id];
    }

    /** وصف مرسَل إليه لإيصال: الزبون للقبض، والمورد أو الفني للصرف */
    public static function receiptInfo(Treasury $r): array
    {
        $party = $r->type === 'income'
            ? ($r->customer ?? $r->maintenanceRecord?->car?->customer)
            : ($r->supplier ?? $r->mechanic);

        return ['type' => 'receipt', 'id' => $r->id, 'name' => $party?->name, 'phone' => $party?->phone ?? null, 'email' => $party?->email ?? null,
            'title' => ($r->type === 'income' ? 'أمر القبض' : 'إذن الصرف') . ' ' . $r->display_no];
    }
}

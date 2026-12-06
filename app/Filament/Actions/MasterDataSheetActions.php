<?php

namespace App\Filament\Actions;

use App\Support\ActivityLogger;
use App\Support\MasterDataSheet;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Storage;

/** زرا "تصدير للتعديل" و"استيراد" لقائمة القطع أو الخدمات (انظر MasterDataSheet). */
class MasterDataSheetActions
{
    /** @param 'parts'|'services' $kind */
    public static function make(string $kind, string $updatePermission): array
    {
        $label = $kind === 'parts' ? 'القطع' : 'الخدمات';
        $cols = implode(' | ', $kind === 'parts' ? MasterDataSheet::PARTS : MasterDataSheet::SERVICES);

        return [
            Action::make('sheet_export')
                ->label('تصدير القائمة للتعديل')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->action(function () use ($kind, $label) {
                    ActivityLogger::log('export', 'تصدير قائمة ' . $label . ' كاملة للتعديل');

                    return $kind === 'parts' ? MasterDataSheet::exportParts() : MasterDataSheet::exportServices();
                }),

            Action::make('sheet_import')
                ->label('استيراد قائمة معدَّلة')
                ->icon('heroicon-o-arrow-up-tray')
                ->color('warning')
                ->visible(fn() => (bool) auth()->user()?->can($updatePermission))
                ->modalHeading('استيراد قائمة ' . $label)
                ->modalDescription("ملف Excel بالأعمدة: {$cols}. الصف الذي فيه «الرقم» يُحدَّث، والصف بلا رقم يُضاف جديدا. لا يُحذف شيء. استعمل ملفا مصدَّرا من هنا.")
                ->form([
                    Forms\Components\FileUpload::make('file')
                        ->label('ملف Excel (.xlsx)')
                        ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
                        ->disk('local')->directory('imports')->required(),
                ])
                ->modalSubmitActionLabel('استيراد')
                ->action(function (array $data) use ($kind, $label) {
                    $path = Storage::disk('local')->path($data['file']);
                    try {
                        $r = MasterDataSheet::import($path, $kind);
                    } catch (\Throwable $e) {
                        report($e);
                        Notification::make()->title('تعذّر قراءة الملف')->body(mb_substr($e->getMessage(), 0, 150))->danger()->send();

                        return;
                    } finally {
                        Storage::disk('local')->delete($data['file']);
                    }
                    ActivityLogger::log('update', "استيراد قائمة {$label}: أُضيف {$r['created']}، حُدِّث {$r['updated']}، دون تغيير {$r['unchanged']}، أخطاء " . count($r['errors']), null, [], ['الأخطاء' => array_slice($r['errors'], 0, 20)]);
                    Notification::make()
                        ->title("اكتمل الاستيراد: أُضيف {$r['created']}، حُدِّث {$r['updated']}، دون تغيير {$r['unchanged']}")
                        ->body($r['errors'] ? 'أخطاء (' . count($r['errors']) . '): ' . implode(' | ', array_slice($r['errors'], 0, 5)) : null)
                        ->{$r['errors'] ? 'warning' : 'success'}()->persistent()->send();
                }),
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Enums;

enum PhotoType: string
{
    case Aerial = 'جوية';
    case Ground = 'أرضية';
    case BoundarySurvey = 'كروكي مساحي';
    case Deed = 'صك';
    case Plan = 'المخطط';
    case SurveyReport = 'التقرير المساحي';
    case PropertySheet = 'الصحيفة العقارية';

    /** Types staff may file a new document under. Aerial stays only for the photos already on record. */
    private const UPLOADABLE = [
        self::Deed, self::BoundarySurvey, self::Plan, self::SurveyReport, self::PropertySheet, self::Ground,
    ];

    public function label(): string
    {
        return __('documents.photo_types.'.$this->value);
    }

    /** @return array<string, string> value => label, for the upload screens */
    public static function uploadOptions(): array
    {
        $options = [];
        foreach (self::UPLOADABLE as $type) {
            $options[$type->value] = $type->label();
        }

        return $options;
    }
}

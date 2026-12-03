<?php

declare(strict_types=1);

return [

    'sides' => [
        'rater' => 'المُقيِّم',
        'rateable' => 'العنصر المُقيَّم',
    ],

    'numbers' => [
        'rating' => 'التقييم',
        'stored_rating' => 'التقييم المحفوظ',
        'minimum_average' => 'الحد الأدنى للمتوسط',
        'min' => 'الحد الأدنى (min)',
        'max' => 'الحد الأقصى (max)',
        'step' => 'الخطوة (step)',
    ],

    'unsaved' => ':side [:model] غير محفوظ: احفظه قبل أن يُقيِّم أو يُقيَّم.',

    'no_key' => ':side [:model] ليس له مفتاح أساسي صالح للاستخدام.',

    'key_too_long' => 'طول مفتاح :side [:model] هو :length حرفًا، وجدول التقييمات يخزّن مفاتيح حتى :max حرفًا فقط.',

    'type_too_long' => 'طول نوع الـ morph لـ :side [:model] هو :length حرفًا، وجدول التقييمات يخزّن أنواعًا حتى :max حرفًا فقط. سجّل اسمًا مستعارًا أقصر باستخدام Relation::morphMap().',

    'invalid_model_setting' => 'يجب أن يحدد الإعداد pharaonic.ratings.model الصنف :class أو صنفًا فرعيًا منه، وليس [:given].',

    'comment_type' => 'يجب أن يكون التعليق نصًا أو null، وليس :type.',

    'comment_utf8' => 'يجب أن يكون التعليق نصًا صالحًا بترميز UTF-8.',

    'comment_too_long' => 'طول التعليق :length بايت، والحد الأقصى للتعليق :max بايت.',

    'no_rateable' => 'التقييم ليس له rateable_type و rateable_id، لذلك مقياس تقييمه غير معروف.',

    'orphaned_rateable' => 'العنصر المُقيَّم [:type] [:key] لهذا التقييم غير موجود، لذلك مقياس تقييمه غير معروف. احذف التقييم اليتيم، أو اربطه بنموذج موجود.',

    'vanished' => 'حُذف التقييم أثناء كتابته :attempts مرات متتالية. حاول مرة أخرى.',

    'cancelled_created' => 'ألغى حدث في النموذج حفظ التقييم، لذلك لم يُنشأ.',

    'cancelled_updated' => 'ألغى حدث في النموذج حفظ التقييم، لذلك لم يُحدَّث.',

    'missing_value' => 'يحتاج التقييم إلى قيمة.',

    'table_exists' => 'الجدول [:table] موجود بالفعل، لذلك لا تستطيع الحزمة pharaonic/laravel-ratings إنشاءه. اضبط pharaonic.ratings.table على اسم آخر، أو انقل الجدول الموجود.',

    'scale_sources' => [
        'model' => 'الدالة ratingScale() للنموذج [:model]',
        'config' => 'إعدادات pharaonic.ratings: min و max و step',
    ],

    'scale_not_array' => ':source: يجب أن تكون مصفوفة تحتوي على min و max و step، وليس :type.',

    'scale_missing_key' => ':source: يجب أن تحتوي على المفتاح [:key].',

    'scale_invalid_number' => ':source: :message',

    'scale_step' => ':source: يجب أن تكون الخطوة أكبر من 0.',

    'scale_range' => ':source: يجب أن يكون max أكبر من min.',

    'scale_steps' => ':source: يجب أن يكون الفرق max - min عددًا صحيحًا من الخطوات، حتى يكون max تقييمًا صالحًا.',

    'scale_description' => 'من :min إلى :max بخطوات مقدارها :step',

    'not_on_scale' => 'التقييم [:value] ليس على مقياس تقييم [:model]: :scale.',

    'number_type' => 'يجب أن يكون :what عددًا صحيحًا أو عشريًا أو نصًا عشريًا، وليس :type.',

    'number_format' => 'يجب أن يكون :what رقمًا عشريًا مثل 4 أو 4.5، وليس [:value].',

    'number_decimals' => ':what [:value] يحتوي على أكثر من :decimals منازل عشرية.',

    'number_range' => ':what [:value] خارج النطاق: يمكن أن يحتوي على :digits أرقام صحيحة كحد أقصى.',

    'number_finite' => 'يجب أن يكون :what رقمًا منتهيًا، وليس [:value].',

];

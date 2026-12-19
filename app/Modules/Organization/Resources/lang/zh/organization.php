<?php

declare(strict_types=1);

return [
    'scopes' => [
        'organization' => '机构',
        'branch' => '分店',
        'person' => '个人',
    ],
    'settings' => [
        'inherited_from' => '继承自：:scope',
        'default' => '默认值',
        'reset' => '恢复为继承值',
    ],
    'errors' => [
        'setting_unknown' => '设置“:key”不存在。',
        'setting_value' => '为“:key”输入的值无效。',
        'setting_scope' => '无法在:scope层级更改设置“:key”。',
        'setting_scope_id' => '请指定相关的:scope。',
        'branch_code_taken' => '代码“:code”已被其他分店使用。',
        'branch_timezone' => '时区“:timezone”未知。',
        'branch_licence_limit' => '您的许可证允许 :max 家分店。如需增加，请联系发行方。',
    ],
    'profile' => [
        'nav_description' => '企业名称、标志、颜色和联系方式。',
        'title' => '组织',
        'intro' => '您公司的形象：显示在应用、电子邮件中，以后也会显示在公开网站上。',
        'nav' => '组织',
        'logo' => '标志',
        'logo_add' => '添加标志',
        'logo_replace' => '更换标志',
        'logo_remove' => '删除标志',
        'logo_hint' => 'PNG、JPG 或 WebP，最大 1 MB。建议使用透明背景。',
        'logo_light' => '浅色背景',
        'logo_dark' => '深色背景',
        'logo_dark_hint' => '浅色版本的标志，用于公共网站和自助终端。若未上传，则使用旁边的标志。',
        'uploading' => '正在上传…',
        'identity' => '形象与设置',
        'name' => '公司名称',
        'color' => '品牌颜色',
        'preview' => '预览',
        'contact_email' => '联系邮箱',
        'contact_phone' => '联系电话',
        'currency' => '货币',
        'currency_hint' => '3 个字母的代码，例如 XOF、EUR。',
        'timezone' => '时区',
        'locale' => '默认语言',
        'save' => '保存',
        'saved' => '已保存。',
    ],
    'locales' => [
        'fr' => 'Français',
        'en' => 'English',
        'zh' => '中文（简体）',
        'de' => 'Deutsch',
        'es' => 'Español',
    ],
];

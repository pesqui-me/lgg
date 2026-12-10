<?php

declare(strict_types=1);

return [
    'nav' => [
        'label' => '主导航',
        'clubs' => '我们的门店',
        'offers' => '套餐',
        'contact' => '联系我们',
        'language' => '语言',
    ],
    'defaults' => [
        'hero_title' => '训练。运动。生活。',
        'hero_subtitle' => '设备齐全的门店、专业教练和简单的会员方案。选择您的门店，今天就开始。',
        'about' => '我们欢迎各个水平的会员，从第一次训练到赛前准备。我们的团队会陪伴您的每一次训练。',
    ],
    'home' => [
        'cta_offers' => '查看套餐',
        'cta_clubs' => '查找门店',
        'clubs_title' => '我们的门店',
        'no_club' => '门店即将上线。',
        'see_club' => '套餐与信息',
        'offers_title' => '我们的套餐',
        'offers_from' => ':club 的价格。各门店价格不同。',
        'no_offer' => '套餐即将上线。',
        'all_offers' => '全部套餐',
        'about_title' => '关于 :brand',
    ],
    'offer' => [
        'buy' => '购买',
        'all_clubs' => '可进入所有门店',
        'one_club' => '可进入 :club',
    ],
    'club' => [
        'offers_title' => '本店套餐',
        'buy_at_desk' => '在线支付即将开通：请到门店前台办理。',
    ],
    'purchase' => [
        'title' => '购买',
        'your_details' => '您的信息',
        'details_hint' => '用于发送收据并在门店接待您。',
        'name' => '姓名',
        'email' => '电子邮箱',
        'phone' => '电话',
        'phone_hint' => '如使用移动支付，请填写移动支付号码。',
        'continue' => '支付 :amount',
        'wait' => '请稍候…',
    ],
    'order' => [
        'title' => '您的订单',
        'paid' => '付款已确认',
        'thanks' => '谢谢，:name！',
        'code_label' => '您的订单代码',
        'next' => '请在 :club 前台出示此代码以开通入场权限。',
        'email_sent' => '收据已发送至 :email。',
        'pending' => '等待付款',
        'pending_title' => '正在等待确认',
        'pending_hint' => '如果您刚刚付款，确认将很快到达，请刷新页面；否则可以继续付款。',
        'pay' => '继续付款',
        'offer' => '套餐',
        'club' => '门店',
        'amount' => '金额',
    ],
    'receipt' => [
        'subject' => ':brand — 您的收据 :code',
        'title' => '谢谢，:name！',
        'intro' => '您向 :brand 的付款已确认。',
        'button' => '查看我的订单',
    ],
    'footer' => [
        'tagline' => '一起运动。',
        'powered' => '由 NOGYM 提供支持',
    ],
    'studio' => [
        'nav' => '网站工作室',
        'title' => '网站工作室',
        'intro' => '首页各语言的文字。留空则使用默认文字。',
        'view' => '查看网站',
        'saved' => '文字已保存。',
        'save' => '保存',
        'default_hint' => '默认：“:text”',
        'fields' => [
            'hero_title' => '主标题',
            'hero_subtitle' => '副标题',
            'about' => '关于我们',
        ],
    ],
    'errors' => [
        'offer_unavailable' => '该套餐在本店已停售。',
        'payment_unavailable' => '在线支付暂不可用。您可以到门店前台办理。',
        'too_many' => '尝试次数过多。请一小时后再试或联系门店。',
    ],
];

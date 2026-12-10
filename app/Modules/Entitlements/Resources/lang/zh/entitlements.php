<?php

declare(strict_types=1);

return [
    'panel' => [
        'title' => '入场权益',
        'none' => '该客户没有入场权益。',
        'all_branches' => '所有门店',
        'period' => ':from 至 :to',
        'from' => '自 :from 起',
        'sessions' => ':count 次',
        'paused_days' => '暂停 :count 天',
        'pause_period' => '暂停期 :from 至 :to',
        'cancelled' => '已取消：:reason',
    ],
    'status' => [
        'scheduled' => '未开始',
        'active' => '有效',
        'paused' => '暂停中',
        'expired' => '已过期',
        'cancelled' => '已取消',
    ],
    'actions' => [
        'pause' => '暂停',
        'resume' => '立即恢复',
        'cancel' => '取消权益',
        'confirm_pause' => '确认暂停',
        'confirm_cancel' => '确认取消',
        'close' => '关闭',
    ],
    'pause' => [
        'start' => '暂停开始日',
        'days' => '天数',
        'left' => '剩余 :count 天',
        'reason' => '原因（可选）',
    ],
    'cancel' => [
        'reason' => '取消原因',
        'hint' => '必填，将保留在客户记录中。',
    ],
    'grant' => [
        'branch' => '门店',
        'offer' => '套餐',
        'starts_on' => '开始日期',
        'action' => '添加权益',
        'hint' => '开始日期在将来即为预售：权益将在当天生效。收款将由销售模块处理。',
    ],
    'errors' => [
        'unknown_client' => '该客户不存在。',
        'offer_not_sold' => '该门店不销售此套餐。',
        'pause_not_allowed' => '此权益不能暂停。',
        'pause_in_past' => '暂停不能从过去开始。',
        'pause_too_short' => '暂停至少 :min 天。',
        'pause_quota' => '此权益还剩 :left 天暂停。',
        'pause_overlap' => '此暂停与另一暂停重叠。',
        'no_pause' => '没有进行中或即将开始的暂停。',
        'already_cancelled' => '此权益已取消。',
        'reason_required' => '请填写至少 5 个字符的原因。',
    ],
];

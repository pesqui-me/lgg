<?php

declare(strict_types=1);

return [
    'nav' => '客户',
    'list' => [
        'title' => '客户',
        'intro' => '每位客户一份档案，所有门店通用。',
        'new' => '新客户',
        'search' => '搜索',
        'search_hint' => '编号、姓名、电话或邮箱',
        'show_archived' => '显示已归档档案',
        'empty' => '暂无客户。',
        'no_match' => '没有符合搜索的客户。',
    ],
    'form' => [
        'new' => '新客户',
        'identity' => '身份与联系方式',
        'create' => '创建档案',
        'save' => '保存',
        'created' => '档案已创建。客户编号：:code',
        'saved' => '档案已保存。',
        'since' => '客户始于 :date',
        'contact_hint' => '必须填写电话或邮箱，以便查找和联系客户。',
        'archive' => '归档档案',
        'archive_confirm' => '归档此档案？仍可查看并可恢复。',
        'archived' => '档案已归档。',
        'archived_badge' => '已归档',
        'restore' => '恢复档案',
    ],
    'fields' => [
        'first_name' => '名',
        'last_name' => '姓',
        'phone' => '电话',
        'email' => '邮箱',
        'birth_date' => '出生日期',
        'gender' => '性别',
        'not_said' => '未说明',
        'home_branch' => '注册门店',
        'notes' => '内部备注',
    ],
    'genders' => [
        'f' => '女',
        'm' => '男',
        'x' => '其他',
    ],
    'duplicates' => [
        'title' => '该客户可能已存在。新建前请核对以下档案：',
        'create_anyway' => '不是同一人，仍然创建',
    ],
    'merge' => [
        'title' => '合并重复档案',
        'intro' => '如果该客户有第二份档案，请输入其编号：缺少的信息将复制到此处，然后归档该档案。保留编号 :code。',
        'code' => '重复档案编号',
        'action' => '合并',
        'confirm' => '将此重复档案合并到本档案？此操作不可撤销。',
        'done' => '档案 :code 已合并到本档案。',
    ],
    'errors' => [
        'name_required' => '姓和名为必填项。',
        'email_invalid' => '邮箱地址无效。',
        'contact_required' => '请至少填写电话或邮箱。',
        'unknown_branch' => '该门店不存在。',
        'merged' => '此档案已合并到另一份档案。',
        'merge_same' => '档案不能与自身合并。',
        'merge_archived' => '两份档案都必须为有效状态。',
        'not_found' => '没有此编号的有效档案。',
    ],
    'home' => [
        'figure_new' => '新客户',
    ],
    'command' => [
        'group' => '客户',
        'new' => '新客户',
        'new_named' => '新客户“:term”',
        'keywords' => '客户, 会员, 注册, 添加, 新建',
    ],
];

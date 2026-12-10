<?php

/*
 * Permission map for the Platform Console realm (BE-022, DEC-040),
 * following the DEC-018 pattern of config/rbac.php: permissions are
 * stable machine codes, the API enforces them per route, the UI only
 * hides/shows the spaces a role may enter.
 *
 * Naming: every key in this realm is `platform.<object>.<action>` —
 * one consistent scheme (the architecture proposal's matrix, E3). The
 * short forms `agencies.delete` / `accounts.manage` mentioned in
 * DEC-040 refer to `platform.agencies.delete` and
 * `platform.accounts.manage` here.
 *
 * Roles: `super_admin` implicitly holds every permission (not listed
 * below, same as the Agency Owner in config/rbac.php). The two
 * destructive permissions — `platform.agencies.delete` and
 * `platform.accounts.manage` — belong to `super_admin` only in v1.
 * `customer_service` is read-only lookup plus tickets; the ticket
 * module itself lands in a later round, so no ticket endpoint exists
 * yet — the keys are declared now so the matrix is complete.
 */
return [
    'permissions' => [
        'platform.overview.view',
        'platform.agencies.view',
        'platform.agencies.create',
        'platform.agencies.update',
        'platform.agencies.lock',
        'platform.agencies.delete',
        'platform.users.view',
        'platform.users.deactivate',
        'platform.audit.view',
        'platform.operations.view',
        'platform.accounts.manage',
        'platform.tickets.view',
        'platform.tickets.reply',
    ],

    'roles' => [
        'platform_admin' => [
            'platform.overview.view',
            'platform.agencies.view',
            'platform.agencies.create',
            'platform.agencies.update',
            'platform.agencies.lock',
            'platform.users.view',
            'platform.users.deactivate',
            'platform.audit.view',
            'platform.operations.view',
            'platform.tickets.view',
            'platform.tickets.reply',
        ],
        'customer_service' => [
            'platform.overview.view',
            'platform.agencies.view',
            'platform.users.view',
            'platform.tickets.view',
            'platform.tickets.reply',
        ],
    ],
];

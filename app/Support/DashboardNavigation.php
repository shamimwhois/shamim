<?php

namespace App\Support;

use App\Enums\AccountPermission;
use App\Enums\AccountRole;
use App\Models\Comment;
use App\Models\ContactInquiry;
use App\Models\User;

/**
 * The dashboard navigation map.
 *
 * A single declarative definition, filtered by permission at render time and
 * memoized per HTTP request so desktop sidenav, collapsed icon rail, and
 * navbar breadcrumb share a single tree and badge computation.
 */
final class DashboardNavigation
{
    private const BADGE_PENDING_COMMENTS = 'pending-comments';

    private const BADGE_UNREAD_INQUIRIES = 'unread-inquiries';

    /**
     * Build the navigation for the given account.
     *
     * @param  string|null  $scope  When set, only items whose route name starts
     *                              with `{$scope}.` survive.
     * @return array<int, array{
     *     label: string,
     *     groups: array<int, array{
     *         key: string,
     *         label: string,
     *         icon: string,
     *         description: string|null,
     *         static: bool,
     *         active: bool,
     *         items: array<int, array{label: string, route: string, pattern: string, icon: string, description: string|null, badge: int}>
     *     }>
     * }>
     */
    public static function for(User $user, ?string $scope = null): array
    {
        $request = request();
        $routeName = $request->route()?->getName() ?? '';
        $cacheKey = '_nav_tree_'.$user->id.'_'.($scope ?? 'all').'_'.$routeName;

        if ($request->route() !== null && $request->attributes->has($cacheKey)) {
            /** @var array<int, array{label: string, groups: array<int, array{key: string, label: string, icon: string, description: string|null, static: bool, active: bool, items: array<int, array{label: string, route: string, pattern: string, icon: string, description: string|null, badge: int}>}>}> $cached */
            $cached = $request->attributes->get($cacheKey);

            return $cached;
        }

        $sections = [];

        foreach (self::sections($user) as $section) {
            $groups = [];

            foreach ($section['groups'] as $group) {
                $items = [];

                foreach ($group['items'] as $item) {
                    if ($scope !== null && ! str_starts_with($item['route'], $scope.'.')) {
                        continue;
                    }

                    if (! $user->hasAnyPermission(...$item['permissions'])) {
                        continue;
                    }

                    $badge = match ($item['badge']) {
                        self::BADGE_PENDING_COMMENTS => self::pendingCommentCount($user),
                        self::BADGE_UNREAD_INQUIRIES => self::unreadInquiryCount($user),
                        default => 0,
                    };

                    $items[] = [
                        'label' => $item['label'],
                        'route' => $item['route'],
                        'pattern' => $item['pattern'],
                        'icon' => $item['icon'],
                        'description' => $item['description'],
                        'badge' => $badge,
                    ];
                }

                if ($items === []) {
                    continue;
                }

                $groups[] = [
                    'key' => $group['key'],
                    'label' => $group['label'],
                    'icon' => $group['icon'],
                    'description' => $group['description'],
                    'static' => $group['static'] || count($items) === 1,
                    'active' => self::isActive($items),
                    'items' => $items,
                ];
            }

            if ($groups !== []) {
                $sections[] = [
                    'label' => $section['label'],
                    'groups' => $groups,
                ];
            }
        }

        if ($request->route() !== null) {
            $request->attributes->set($cacheKey, $sections);
        }

        return $sections;
    }

    /**
     * Count the comments awaiting moderation on active (non-trashed) posts.
     *
     * Memoized on the active HTTP request so expanded sidenav, collapsed icon
     * rail, and top navbar share a single COUNT query per request.
     */
    public static function pendingCommentCount(User $user): int
    {
        $request = request();
        $cacheKey = '_nav_pending_comments_'.$user->id;

        if ($request->route() !== null && $request->attributes->has($cacheKey)) {
            return (int) $request->attributes->get($cacheKey);
        }

        $count = Comment::query()
            ->pending()
            ->whereHas(
                'post',
                fn ($postQuery) => $postQuery->when(
                    ! $user->hasPermission(AccountPermission::ModerateComments),
                    fn ($scoped) => $scoped->where('user_id', $user->id),
                ),
            )
            ->count();

        if ($request->route() !== null) {
            $request->attributes->set($cacheKey, $count);
        }

        return $count;
    }

    /**
     * Count unread hiring/contact inquiries for administrators.
     */
    public static function unreadInquiryCount(User $user): int
    {
        if (! $user->hasPermission(AccountPermission::AccessAdminPanel)) {
            return 0;
        }

        $request = request();
        $cacheKey = '_nav_unread_inquiries_'.$user->id;

        if ($request->route() !== null && $request->attributes->has($cacheKey)) {
            return (int) $request->attributes->get($cacheKey);
        }

        $count = ContactInquiry::query()->unread()->count();

        if ($request->route() !== null) {
            $request->attributes->set($cacheKey, $count);
        }

        return $count;
    }

    /**
     * Whether any of the given items matches the current request.
     *
     * @param  array<int, array{pattern: string}>  $items
     */
    private static function isActive(array $items): bool
    {
        foreach ($items as $item) {
            if (request()->routeIs($item['pattern'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * The unfiltered navigation definition.
     *
     * @return array<int, array{
     *     label: string,
     *     groups: array<int, array{
     *         key: string,
     *         label: string,
     *         icon: string,
     *         description: string|null,
     *         static: bool,
     *         items: array<int, array{
     *             label: string,
     *             route: string,
     *             pattern: string,
     *             icon: string,
     *             description: string|null,
     *             permissions: array<int, AccountPermission>,
     *             badge: string|null
     *         }>
     *     }>
     * }>
     */
    private static function sections(User $user): array
    {
        $overviewItems = [];

        // Sellers and Admins redirect away from `/dashboard`, so only plain Users
        // see `dashboard.index` as their home overview. Every signed-in account
        // gets direct access to their purchased Library & Orders.
        if ($user->accountRole() === AccountRole::User) {
            $overviewItems[] = [
                'label' => __('Overview'),
                'route' => 'dashboard.index',
                'pattern' => 'dashboard.index',
                'icon' => 'squares-2x2',
                'description' => __('Key metrics and recent activity'),
                'permissions' => [AccountPermission::CreatePost],
                'badge' => null,
            ];
        }

        $overviewItems[] = [
            'label' => __('Library & Orders'),
            'route' => 'dashboard.orders',
            'pattern' => 'dashboard.orders',
            'icon' => 'archive-box',
            'description' => __('Downloads, licenses, and invoices'),
            'permissions' => [AccountPermission::CreatePost],
            'badge' => null,
        ];

        $adminSection = [
            'label' => __('Admin Console'),
            'groups' => [
                [
                    'key' => 'administration',
                    'label' => __('Administration'),
                    'icon' => 'shield-check',
                    'description' => __('Platform management'),
                    'static' => false,
                    'items' => [
                        [
                            'label' => __('Overview'),
                            'route' => 'admin.dashboard',
                            'pattern' => 'admin.dashboard',
                            'icon' => 'shield-check',
                            'description' => __('Platform health'),
                            'permissions' => [AccountPermission::AccessAdminPanel],
                            'badge' => null,
                        ],
                        [
                            'label' => __('Users'),
                            'route' => 'admin.users',
                            'pattern' => 'admin.users',
                            'icon' => 'user-group',
                            'description' => __('Accounts and roles'),
                            'permissions' => [AccountPermission::ManageUsers],
                            'badge' => null,
                        ],
                        [
                            'label' => __('Orders & Invoices'),
                            'route' => 'admin.orders',
                            'pattern' => 'admin.orders',
                            'icon' => 'receipt-percent',
                            'description' => __('Verify payments and issue refunds'),
                            'permissions' => [AccountPermission::ViewAnySales],
                            'badge' => null,
                        ],
                        [
                            'label' => __('Hiring Inbox'),
                            'route' => 'admin.inquiries',
                            'pattern' => 'admin.inquiries',
                            'icon' => 'inbox',
                            'description' => __('Portfolio and recruiting inquiries'),
                            'permissions' => [AccountPermission::AccessAdminPanel],
                            'badge' => self::BADGE_UNREAD_INQUIRIES,
                        ],
                        [
                            'label' => __('Platform Settings'),
                            'route' => 'admin.settings',
                            'pattern' => 'admin.settings',
                            'icon' => 'adjustments-horizontal',
                            'description' => __('Brand, CV manager, and billing profile'),
                            'permissions' => [AccountPermission::AccessAdminPanel],
                            'badge' => null,
                        ],
                        [
                            'label' => __('Payment Gateways'),
                            'route' => 'admin.payments',
                            'pattern' => 'admin.payments',
                            'icon' => 'credit-card',
                            'description' => __('Gateways, webhooks, and live mode'),
                            'permissions' => [AccountPermission::ConfigurePayments],
                            'badge' => null,
                        ],
                    ],
                ],
            ],
        ];

        $sellerSection = [
            'label' => __('Seller Studio'),
            'groups' => [
                [
                    'key' => 'selling',
                    'label' => __('Selling'),
                    'icon' => 'building-storefront',
                    'description' => __('Your storefront'),
                    'static' => false,
                    'items' => [
                        [
                            'label' => __('Overview'),
                            'route' => 'seller.dashboard',
                            'pattern' => 'seller.dashboard',
                            'icon' => 'building-storefront',
                            'description' => __('Revenue, commission, and sales'),
                            'permissions' => [AccountPermission::CreateProduct],
                            'badge' => null,
                        ],
                        [
                            'label' => __('Packages'),
                            'route' => 'seller.products.index',
                            'pattern' => 'seller.products.*',
                            'icon' => 'cube',
                            'description' => __('Create and publish digital products'),
                            'permissions' => [AccountPermission::CreateProduct],
                            'badge' => null,
                        ],
                    ],
                ],
            ],
        ];

        $workspaceSections = [
            [
                'label' => __('Home'),
                'groups' => [
                    [
                        'key' => 'overview',
                        'label' => __('Overview'),
                        'icon' => 'squares-2x2',
                        'description' => __('Your workspace and library'),
                        'static' => count($overviewItems) === 1,
                        'items' => $overviewItems,
                    ],
                ],
            ],
            [
                'label' => __('Writing'),
                'groups' => [
                    [
                        'key' => 'content',
                        'label' => __('Content'),
                        'icon' => 'document-text',
                        'description' => __('Posts, comments and taxonomy'),
                        'static' => false,
                        'items' => [
                            [
                                'label' => __('Posts'),
                                'route' => 'dashboard.posts.index',
                                'pattern' => 'dashboard.posts.*',
                                'icon' => 'document-text',
                                'description' => __('Drafts, published and archived'),
                                'permissions' => [AccountPermission::CreatePost],
                                'badge' => null,
                            ],
                            [
                                'label' => __('Comments'),
                                'route' => 'dashboard.comments',
                                'pattern' => 'dashboard.comments',
                                'icon' => 'chat-bubble-left-right',
                                'description' => __('Moderation queue'),
                                'permissions' => [AccountPermission::CreatePost],
                                'badge' => self::BADGE_PENDING_COMMENTS,
                            ],
                            [
                                'label' => __('Taxonomy'),
                                'route' => 'dashboard.taxonomy',
                                'pattern' => 'dashboard.taxonomy',
                                'icon' => 'tag',
                                'description' => __('Categories and tags'),
                                'permissions' => [AccountPermission::ManageTaxonomy],
                                'badge' => null,
                            ],
                        ],
                    ],
                ],
            ],
        ];

        // Put the role's primary console at the top of the sidebar for instant access.
        return match ($user->accountRole()) {
            AccountRole::Admin => [$adminSection, $sellerSection, ...$workspaceSections],
            AccountRole::Seller => [$sellerSection, ...$workspaceSections, $adminSection],
            AccountRole::User => [...$workspaceSections, $sellerSection, $adminSection],
        };
    }
}

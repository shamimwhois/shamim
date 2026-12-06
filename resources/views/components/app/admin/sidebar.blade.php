@props([
    'variant' => 'default',
])

@php
    /**
     * The admin role's sidebar.
     *
     * Composes the shared permission-filtered navigation in
     * `components/app/ui/nav.blade.php` under the `Admin Console` landmark so
     * admins see Administration at the top alongside Seller Studio and Writing.
     *
     * `variant="icons"` is the collapsed rail: the same destinations, one icon
     * per leaf, and no sections or group headers because neither survives being
     * reduced to an icon.
     */
    $label = __('Admin Console');
@endphp

@if ($variant === 'icons')
    <x-app.ui.nav-icons :label="$label" />
@else
    <x-app.ui.nav :label="$label" />
@endif

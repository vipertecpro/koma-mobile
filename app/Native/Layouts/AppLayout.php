<?php

namespace App\Native\Layouts;

use App\Native\Brand;
use App\Native\Screen;
use App\Native\Unread;
use Native\Mobile\Edge\Layouts\Builders\NavBar;
use Native\Mobile\Edge\Layouts\Builders\Tab;
use Native\Mobile\Edge\Layouts\Builders\TabBar;
use Native\Mobile\Edge\Layouts\NativeLayout;
use Native\Mobile\Edge\NativeComponent;

/**
 * The chrome around every screen a fan reaches once the app is open: a title bar at the top and
 * three tabs at the bottom (Home, Series, Me), drawn by the platform itself. On iOS that's a
 * SwiftUI TabView with a NavigationStack per tab, Liquid Glass included; on Android a Material 3
 * Scaffold and NavigationBar.
 *
 * Screens pushed from a tab (a series, a post, a profile) stay inside this layout and the title
 * bar gains a back chevron, as fans expect from any iPhone or Android app. iOS shows the tab bar on
 * the three tab roots only. A screen whose hidesTabBar() says yes (a post with its comment box,
 * the composer) never shows it, so the floating bar can't cover the box at its foot.
 */
class AppLayout extends NativeLayout
{
    /** The three tab roots. A screen at one of these paths has nothing to go back to. */
    public const TABS = ['/', '/series', '/messages', '/me'];

    public function usesNativeChrome(): bool
    {
        return true;
    }

    public function navBar(NativeComponent $screen): ?NavBar
    {
        $bar = NavBar::make()->title($screen->navTitle());

        return method_exists($screen, 'isTabRoot') && $screen->isTabRoot()
            ? $bar->displayMode('large')
            : $bar->back()->displayMode('inline');
    }

    public function tabBar(NativeComponent $screen): ?TabBar
    {
        // A screen with a box to write in at its foot hides the tabs, which would cover it.
        if ($screen instanceof Screen && $screen->hidesTabBar()) {
            return null;
        }

        return TabBar::make()
            ->labelVisibility('labeled')
            ->activeColor(Brand::hex((string) Brand::value('accent-fill')))
            ->add(Tab::link('Home', '/', ios: 'house', android: 'home'))
            ->add(Tab::link('Series', '/series', ios: 'play.rectangle.on.rectangle', android: 'video_library'))
            ->add($this->messagesTab())
            ->add(Tab::link('Me', '/me', ios: 'person.crop.circle', android: 'account_circle'));
    }

    /** Messages, with the unread count from the last pulse as its badge. */
    private function messagesTab(): Tab
    {
        $tab = Tab::link('Messages', '/messages', ios: 'bubble.left.and.bubble.right', android: 'chat');
        $badge = Unread::badge();

        return $badge !== null ? $tab->badge($badge) : $tab;
    }
}

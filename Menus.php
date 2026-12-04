<?php

$all_menus = [
	['title' => _('Home'), 'active' => $route['controller'] == 'Home', 'url' => 'home', 'icon' => 'house'],
	['title' => ngettext('User', 'Users', 2), 'active' => $route['controller'] == 'Users', 'url' => 'users', 'icon' => 'users'],
	['title' => ngettext('Monthly Cash', 'Monthly Cashes', 2), 'active' => $route['controller'] == 'Monthly_Cashes', 'url' => 'monthly-cashes', 'icon' => 'dollar-sign'],
	['title' => ngettext('Expense', 'Expenses', 2), 'active' => $route['controller'] == 'Expenses', 'url' => 'expenses', 'icon' => 'basket-shopping'],
	['title' => ngettext('Meetup', 'Meetups', 2), 'active' => $route['controller'] == 'Meetups', 'url' => 'meetups', 'icon' => 'calendar-days'],
	['title' => ngettext('Post', 'Posts', 2), 'active' => $route['controller'] == 'Posts' && ($_SERVER['REQUEST_URI'] ?? '') !== Utilities::link_to('about-us'), 'url' => 'posts', 'icon' => 'list']
];

$menus = match (ROLE) {
	Role::Anonymous => [$all_menus[0]],
	Role::Admin, Role::Anggota, Role::Bendahara, Role::Pengurus => $all_menus,
};

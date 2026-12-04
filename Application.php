<?php

abstract class Application {
	protected PDO $_db;
	protected string $_controller;
	protected string $_method;
	protected array $_param;
	/** Page body and inline script, readable by index.php but only written by modules. */
	public protected(set) string $content    = '';
	public protected(set) string $javascript = '';
	protected string $_pagination = '';
	protected string $_query      = '';
	protected string $_order_by   = '';
	protected array $_order_fields = [];
	protected array $_rows = [];
	protected array $_limits = [];
	protected int $_limit  = 10;
	protected int $_page   = 1;
	protected int $_offset = 0;
	protected ?array $_error_messages = [];
	protected ?Alert $_alert = null;
	protected array $_select_period_options = [];
	protected array $_periods = [];
	protected DateTime $_now;
	protected IntlDateFormatter $_date_formatter;
	protected IntlDateFormatter $_datetime_formatter;
	protected IntlDateFormatter $_period_formatter;
	protected IntlDateFormatter $_month_formatter;
	protected IntlDateFormatter $_month_name_formatter;

	function __construct(PDO $db, array $route = []) {
		$this->_db         = $db;
		$this->_controller = $route['controller'] ?? '';
		$this->_method     = $route['method'] ?? 'index';
		// Named route groups that did not take part in the match are simply absent; default them to null.
		$this->_param      = ($route['param'] ?? []) + ['locale' => null, 'id' => null, 'alias' => null, 'slug' => null];
		$this->_limits     = $this->_cached('limits', fn() => [10, 25, 50, 100]);
		$this->_now        = new DateTime;
		$_SESSION['error_messages'] ??= [];
		// Typed reference: anything other than an Alert (e.g. an array from an older version) is dropped.
		($_SESSION['alert'] ?? null) instanceof Alert || $_SESSION['alert'] = null;
		$this->_error_messages = &$_SESSION['error_messages'];
		$this->_alert          = &$_SESSION['alert'];
		$formatter = fn(string $pattern): IntlDateFormatter => new IntlDateFormatter(
			locale: 'id_ID',
			dateType: IntlDateFormatter::LONG,
			timeType: IntlDateFormatter::NONE,
			timezone: 'UTC',
			calendar: IntlDateFormatter::GREGORIAN,
			pattern: $pattern,
		);
		$this->_date_formatter     = $formatter('d MMM yyyy');
		$this->_datetime_formatter = $formatter('d MMM yyyy HH.mm');
		$this->_period_formatter   = $formatter('MMM yyyy');
		$this->_month_formatter    = $formatter('MMM');
		$this->_month_name_formatter = $formatter('MMMM');
		$this->_select_period_options = $this->_cached('select_period_options', function () {
			$options = ['' => '&raquo;'];
			foreach (new DatePeriod(new DateTime('2013-01-01'), new DateInterval('P1M'), $this->_now) as $date) {
				$options[$date->format('Ym')] = $this->_period_formatter->format($date);
			}
			return $options;
		});
		$this->_periods = $this->_cached('periods', function () {
			$periods = [];
			$start   = (clone $this->_now)->setDate((int) $this->_now->format('Y') - 1, 1, 1);
			foreach (new DatePeriod($start, new DateInterval('P1M'), $this->_now) as $date) {
				$periods[$date->format('Ym')] = $this->_month_formatter->format($date);
			}
			return $periods;
		});
	}

	/** Fetches a value from APCu, computing and storing it on a cache miss (or when APCu is unavailable). */
	protected function _cached(string $key, callable $compute): mixed {
		if (function_exists('apcu_fetch')) {
			$value = apcu_fetch($key, $hit);
			if ($hit) {
				return $value;
			}
		}
		$value = $compute();
		function_exists('apcu_add') && apcu_add($key, $value);
		return $value;
	}

	/** Runs a parameterized query and returns the first column of the first row. */
	#[\NoDiscard]
	protected function _scalar(string $sql, array $params = []): mixed {
		$stmt = $this->_db->prepare($sql);
		$stmt->execute($params);
		return $stmt->fetchColumn();
	}

	/** True when no other record (ignoring the one being edited) has $value in $column. */
	#[\NoDiscard]
	protected function _unique(string $table, string $column, mixed $value): bool {
		$sql    = "SELECT COUNT(1) FROM $table WHERE \"$column\" = ?";
		$params = [$value];
		if ($this->_param['id']) {
			$sql     .= ' AND id <> ?';
			$params[] = $this->_param['id'];
		}
		return !$this->_scalar($sql . ($table === 'mv_users' ? ' AND resign IS NULL' : ''), $params);
	}

	/** Formats a "YYYYMM" period (optionally shifted by whole months) as "MMM yyyy"; empty string when missing. */
	protected function _format_period(int|string|null $period, int $add_months = 0): string {
		$date = $period ? DateTime::createFromFormat('!Ym', (string) $period) : false;
		if (!$date) {
			return '';
		}
		$add_months && $date->modify(sprintf('%+d month', $add_months));
		return (string) $this->_period_formatter->format($date);
	}

	/** Month names in the app's locale, keyed by two-digit month number ("01" => "Januari"). */
	protected function _month_names(): array {
		$names = [];
		foreach (range(1, 12) as $month) {
			$names[sprintf('%02d', $month)] = (string) $this->_month_name_formatter->format(new DateTime()->setDate(2000, $month, 1));
		}
		return $names;
	}

	/** Page title row: icon and heading on the left, optional actions (search form, buttons) on the right. */
	protected function _page_header(string $icon, string $title, string $actions = ''): string {
		return '<div class="d-flex flex-wrap align-items-center gap-2 my-3">'
			. '<h2 class="h3 mb-0 me-auto">' . ($icon ? '<i class="fa-solid fa-' . $icon . ' me-2" aria-hidden="true"></i>' : '') . $title . '</h2>'
			. $actions
			. '</div>';
	}

	/** GET search form for list pages, with optional extra buttons after the search button. */
	protected function _search_form(string $action, array $get, string $placeholder, string $extra = ''): string {
		return '<form method="GET" action="' . $action . '" class="d-flex flex-wrap gap-2" role="search">'
			. '<input type="search" name="q" value="' . htmlspecialchars((string) ($get['q'] ?? '')) . '" class="form-control w-auto" placeholder="' . $placeholder . '" aria-label="' . $placeholder . '">'
			. '<button type="submit" class="btn btn-outline-secondary"><i class="fa-solid fa-magnifying-glass me-1" aria-hidden="true"></i>' . _('Search') . '</button>'
			. $extra
			. '</form>';
	}

	/** A link styled as a button, with a Font Awesome icon. */
	protected function _button_link(string $url, string $icon, string $label, string $style = 'outline-secondary'): string {
		return '<a href="' . $url . '" class="btn btn-' . $style . '"><i class="fa-solid fa-' . $icon . ' me-1" aria-hidden="true"></i>' . $label . '</a>';
	}

	/** Returns the validation error message for a form field, or an empty string. */
	protected function _err(string $field): string {
		return (string) ($this->_error_messages[$field] ?? '');
	}

	function index(array $get, array $post, array $files): void {
		$stmt = $this->_db->prepare("SELECT r.query FROM modules m JOIN routes r ON m.id = r.module_id WHERE m.name = ? AND r.module_method = 'index'");
		$stmt->execute([static::class]);
		$this->_query = (string) $stmt->fetchColumn();
		$order_by = $get['order_by'] ?? null;
		if (is_string($order_by) && array_key_exists($order_by, $this->_order_fields)) {
			$this->_order_by = $this->_order_fields[$order_by];
			return;
		}
		$this->_order_by = array_first($this->_order_fields) ?? '1';
	}

	protected function _paginate(array $get, string $form_action, array $params = [], string $fields = ''): void {
		$limit_index   = (int) ($get['limit'] ?? 0);
		$this->_limit  = $this->_limits[$limit_index] ?? $this->_limits[0];
		$stmt          = $this->_db->prepare(strtr($this->_query, ['*' => 'COUNT(1)']));
		$stmt->execute($params);
		$total_rows_in_db = (int) $stmt->fetchColumn();
		$total_pages      = max(1, (int) ceil($total_rows_in_db / $this->_limit));
		// Out-of-range ?page= values land on the first or last page instead of an empty list.
		$this->_page   = clamp((int) ($get['page'] ?? 1), min: 1, max: $total_pages);
		$this->_offset = ($this->_page - 1) * $this->_limit;

		$fields && $this->_query = strtr($this->_query, ['*' => $fields]);
		$stmt = $this->_db->prepare($this->_query . " ORDER BY $this->_order_by LIMIT $this->_limit OFFSET $this->_offset");
		$stmt->execute($params);
		$total_rows_limited = $stmt->rowCount();
		$this->_rows        = [];
		while ($row = $stmt->fetchObject()) {
			$this->_rows[] = $row;
		}

		// Sort and page-size selects submit their form; page numbers are plain links that keep the other query parameters.
		$query   = fn(array $changes): string => '?' . http_build_query(array_filter(array_merge(array_intersect_key($get, array_flip(['q', 'order_by', 'limit'])), $changes), fn($v) => $v !== null && $v !== ''));
		$this->_pagination .= '<form method="GET" action="' . $form_action . '" class="d-flex flex-wrap align-items-center justify-content-end gap-2 mb-2 small">';
		!empty($get['q']) && $this->_pagination .= '<input type="hidden" name="q" value="' . htmlspecialchars((string) $get['q']) . '">';
		$this->_pagination .= '<label class="d-flex align-items-center gap-1 fw-semibold"><i class="fa-solid fa-arrow-down-a-z" aria-hidden="true"></i>' . _('Sort by') . '<select class="form-select form-select-sm w-auto fw-normal" name="order_by" onchange="this.form.requestSubmit()">';
		foreach ($this->_order_fields as $key => $value) {
			$this->_pagination .= '<option value="' . $key . '"' . ($value == $this->_order_by ? ' selected' : '') . '>' . $key . '</option>';
		}
		$this->_pagination .= '</select></label><label class="d-flex align-items-center gap-1 fw-semibold"><i class="fa-solid fa-arrow-down-short-wide" aria-hidden="true"></i>' . _('Size per page') . '<select class="form-select form-select-sm w-auto fw-normal" name="limit" onchange="this.form.requestSubmit()">';
		foreach ($this->_limits as $k => $v) {
			$this->_pagination .= "<option value=\"$k\"" . ($v == $this->_limit ? ' selected' : '') . ">$v</option>";
		}
		$this->_pagination .= '</select></label>';
		if ($total_rows_in_db > $this->_limit) {
			$this->_pagination .= '<span class="fw-semibold"><i class="fa-solid fa-arrow-down-1-9 me-1" aria-hidden="true"></i>' . sprintf(_('Total %d of %d items , Page'), $total_rows_limited, $total_rows_in_db) . '</span>'
				. '<nav aria-label="' . _('Page') . '"><ul class="pagination pagination-sm mb-0">';
			foreach (range(1, $total_pages) as $i) {
				$this->_pagination .= $i == $this->_page
					? '<li class="page-item active" aria-current="page"><span class="page-link">' . $i . '</span></li>'
					: '<li class="page-item"><a class="page-link" href="' . htmlspecialchars($query(['page' => $i])) . '">' . $i . '</a></li>';
			}
			$this->_pagination .= '</ul></nav><span class="fw-semibold">' . sprintf(_('of %d pages'), $total_pages) . '</span>';
		}
		$this->_pagination .= '</form>';
	}

	/** Right-hand navbar items: About Us, the account (or Login) menu and the language switcher. */
	function get_right_menu(): string {
		$about = ($_SERVER['REQUEST_URI'] ?? '') === Utilities::link_to('about-us');
		$menu  = '<li class="nav-item"><a class="nav-link' . ($about ? ' active" aria-current="page' : '') . '" href="' . Utilities::link_to('about-us') . '"><i class="fa-solid fa-circle-info me-1" aria-hidden="true"></i>' . _('About Us') . '</a></li>';
		if (!empty($_SESSION['user_id'])) {
			$alias = htmlspecialchars((string) $this->_scalar('SELECT alias FROM users WHERE id = ?', [$_SESSION['user_id']]));
			$menu .= '<li class="nav-item dropdown">'
				. '<a class="nav-link dropdown-toggle' . ($this->_controller == 'Sessions' ? ' active' : '') . '" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false"><i class="fa-solid fa-user me-1" aria-hidden="true"></i>' . _('Welcome') . ' ' . $alias . '</a>'
				. '<ul class="dropdown-menu dropdown-menu-end">'
				. '<li><a class="dropdown-item" href="' . Utilities::link_to('sessions/mine') . '"><i class="fa-solid fa-id-card me-2" aria-hidden="true"></i>' . _('About Me') . '</a></li>'
				. '<li><a class="dropdown-item" href="' . Utilities::link_to('sessions/destroy') . '"><i class="fa-solid fa-right-from-bracket me-2" aria-hidden="true"></i>' . _('Logout') . '</a></li>'
				. '</ul></li>';
		} else {
			$menu .= '<li class="nav-item"><a class="nav-link' . ($this->_controller == 'Sessions' ? ' active" aria-current="page' : '') . '" href="' . Utilities::link_to('sessions/new') . '"><i class="fa-solid fa-right-to-bracket me-1" aria-hidden="true"></i>' . _('Login') . '</a></li>';
		}
		$current = $_SESSION['locale'];
		$menu   .= '<li class="nav-item dropdown">'
			. '<a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="' . LOCALES[$current] . '"><img alt="' . $current . '" src="/images/' . $current . '.png"></a>'
			. '<ul class="dropdown-menu dropdown-menu-end">';
		foreach (LOCALES as $k => $v) {
			if ($k == $current) {
				continue;
			}
			$url   = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' ? preg_replace('/^\/' . preg_quote($current, '/') . '/', $k, $_SERVER['REQUEST_URI'] ?? '') : "$k/home";
			$menu .= '<li><a class="dropdown-item" href="/' . ltrim((string) $url, '/') . '"><img alt="" src="/images/' . $k . '.png" class="me-2">' . $v . '</a></li>';
		}
		return $menu . '</ul></li>';
	}

	/** Inserts the columns of $data that exist in $table, stamping the audit columns; returns the new id. */
	protected function _db_insert(string $table, array $data = []): int|string|false {
		// The audit columns are named modified_* (as in _db_update), not last_modified_*.
		foreach (['created_by', 'modified_by'] as $k) {
			$data[$k] = $_SESSION['user_id'] ?? null;
		}
		foreach (['created_ip', 'modified_ip'] as $k) {
			$data[$k] = Utilities::get_real_ip_address();
		}
		foreach (['created_at', 'modified_at'] as $k) {
			$data[$k] = $this->_now->format('Y-m-d H:i:s');
		}
		$fields = [];
		$params = [];
		$result = $this->_db->query("SELECT * FROM $table LIMIT 0 OFFSET 1");
		foreach (range(0, $result->columnCount() - 1) as $i) {
			$field = $result->getColumnMeta($i);
			if ($field['name'] == 'id' || !isset($data[$field['name']])) continue;
			$fields[] = sprintf('"%s"', $field['name']);
			$params[] = $data[$field['name']] ?: null;
		}
		$stmt = $this->_db->prepare(sprintf('INSERT INTO %s (%s) VALUES (%s) RETURNING "id"', $table, implode(', ', $fields), implode(', ', array_fill(0, count($fields), '?'))));
		$stmt->execute($params);
		return $stmt->fetchColumn();
	}

	protected function _db_update(string $table, array $data = []): int {
		$skipped_fields = ['id', 'created_by', 'created_ip', 'created_at'];
		$data['modified_by'] = $_SESSION['user_id'] ?? null;
		$data['modified_ip'] = Utilities::get_real_ip_address();
		$data['modified_at'] = $this->_now->format('Y-m-d H:i:s');
		$query = "UPDATE $table SET";
		$result = $this->_db->query("SELECT * FROM $table LIMIT 0 OFFSET 1");
		$params = [];
		$k = 0;
		foreach (range(0, $result->columnCount() - 1) as $i) {
			$field = $result->getColumnMeta($i);
			if (in_array($field['name'], $skipped_fields) || !isset($data[$field['name']])) continue;
			$query .= ($k++ ? ',' : '') . sprintf(' "%s" = ?', $field['name']);
			$params[] = $data[$field['name']] ?: null;
		}
		$query .= ' WHERE id = ?';
		$params[] = $data['id'];
		$stmt = $this->_db->prepare($query);
		$stmt->execute($params);
		return $stmt->rowCount();
	}

	protected function _db_delete(string $table, int|string $id): int {
		$stmt = $this->_db->prepare("DELETE FROM $table WHERE id = ?");
		$stmt->execute([$id]);
		return $stmt->rowCount();
	}

	protected function _get_form_notification(): string {
		return $this->_alert ? '<div class="alert alert-' . $this->_alert->type->value . ' alert-dismissible fade show" role="alert">' . $this->_alert->message . '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>' : '';
	}

	protected function _allowed_to_access_link(string $controller, string $method = 'index'): bool {
		return ROLE->can($controller, $method);
	}
}
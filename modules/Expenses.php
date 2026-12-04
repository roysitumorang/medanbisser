<?php

class Expenses extends Application {
	function __construct(PDO $db, array $route) {
		parent::__construct($db, $route);
		$this->_order_fields = $this->_cached('expenses_order_fields', fn() => ['Tanggal' => 'dot DESC']);
	}

	#[\Override]
	function index(array $get, array $post, array $files): void {
		parent::index($get, $post, $files);
		$params = [];
		if (!empty($get['q'])) {
			$params = [sprintf('%%%s%%', strtolower($get['q']))];
			$this->_query .= ' WHERE LOWER(description) LIKE ?';
		}
		$this->_paginate($get, Utilities::link_to('expenses'), $params, 'id, dot, description, amount');

		$this->content .= $this->_page_header('basket-shopping', ngettext('Expense', 'Expenses', 2), $this->_search_form(Utilities::link_to('expenses'), $get, _('Search'),
				$this->_allowed_to_access_link('Expenses', 'new') ? $this->_button_link(Utilities::link_to('expenses/new'), 'plus', _('New'), 'primary') : '')) .
			$this->_pagination .
			'<div class="table-responsive"><table class="table align-middle table-striped table-hover table-sm">
				<thead>
					<tr>
						<th class="text-center">' . _('Date') . '</th>
						<th class="text-center">' . _('Description') . '</th>
						<th class="text-center">' . _('Amount') . '</th>
						<th class="text-center">#</th>
					</tr>
				</thead>
				<tbody>';

		foreach ($this->_rows as $row) {
			$this->content .=
					"<tr class=\"text-nowrap\">
						<td class=\"text-end\">" . $this->_date_formatter->format(new DateTime($row->dot)) . "</td>
						<td>{$row->description}</td>
						<td class=\"text-end\">" . number_format((float) $row->amount) . "</td>
						<td>" .
			($this->_allowed_to_access_link('Expenses', 'edit') ? "<a href=\"" . Utilities::link_to("expenses/{$row->id}/edit") . "\" class=\"btn btn-sm btn-outline-primary text-nowrap\"><i class=\"fa-solid fa-pen-to-square me-1\" aria-hidden=\"true\"></i>" . _('Edit') . "</a>" : '') .
						"</td>
					</tr>";
		}

		$this->content .=<<<CONTENT
				</tbody>
			</table></div>
			$this->_pagination
CONTENT;
	}

	function new(array $get, array $post, array $files): void {
		$this->_form($get, $post, Utilities::link_to('expenses/create'));
	}

	function create(array $get, array $post, array $files): void {
		$this->_validate($post, $files);
		$original_post = $post;
		if ($this->_error_messages) {
			$this->_form($get, $original_post, Utilities::link_to('expenses/create'));
			return;
		}
		krsort($post['dot']);
		$dot = new DateTime(implode('-', $post['dot']))->format('Y-m-d');
		$id = parent::_db_insert('expenses', array_merge($post, ['dot' => $dot]));
		$this->_alert = Alert::success(_('Expense created successfully'));
		Utilities::redirect_to("expenses/$id/edit");
	}

	function edit(array $get, array $post, array $files): void {
		$expense = $this->_prepare_data();
		foreach ($expense as $k => $v) {
			if (isset($post[$k])) continue;
			if ($k == 'dot' && $v) {
				list($year, $month, $day) = explode('-', $v);
				$v = ['year' => $year, 'month' => $month, 'day' => $day];
			}
			$post[$k] = $v;
		}
		$this->_form($get, $post, Utilities::link_to("expenses/$expense->id/update"));
	}

	function update(array $get, array $post, array $files): void {
		$expense = $this->_prepare_data();
		$this->_validate($post, $files);
		if ($this->_error_messages) {
			$this->_alert = Alert::danger(_('Record invalid'));
			$this->_form($get, $post, Utilities::link_to("expenses/$expense->id/update"));
			return;
		}
		krsort($post['dot']);
		$dot = new DateTime(implode('-', $post['dot']))->format('Y-m-d');
		parent::_db_update('expenses', array_merge($post, ['dot' => $dot]));
		$this->_alert = Alert::success(_('Expense updated successfully'));
		Utilities::redirect_to("expenses/$expense->id/edit");
	}

	private function _form($get, $post, $action) {
		$this->content .=
		$this->_page_header('basket-shopping', ngettext('Expense', 'Expenses', 1)) .
		$this->_get_form_notification() .
		'<form action="' . $action . '" method="POST" enctype="multipart/form-data" role="form">
			<input type="hidden" name="id" value="' . $this->_param['id'] . '">
			<div class="row g-2 mb-2">
				<div class="col-sm-2">
					<label for="dot" class="col-form-label">* ' . _('Date') . '</label>
				</div>
				<div class="col-12 col-sm-6 col-md-8' . ($this->_err('dot') ? ' has-error' : '') . '">
					<div class="d-flex gap-2 align-items-center"><select class="form-select w-auto" id="dot_day" name="dot[day]">
						<option value="">&raquo;</option>';
					foreach (range(1, 31) as $i) {
						$d = sprintf('%02d', $i);
						$this->content .= '<option value="' . $d . '"' . ($d == ($post['dot']['day'] ?? '') ? ' selected' : '') . '>' . $d . '</option>';
					}
					$this->content .= '
					</select> - <select class="form-select w-auto" id="dot_month" name="dot[month]">
						<option value="">&raquo;</option>';
					foreach ($this->_month_names() as $m => $v) {
						$this->content .= '<option value="' . $m . '"' . ($m == ($post['dot']['month'] ?? '') ? ' selected' : '') . '>' . $v . '</option>';
					}
					$this->content .= '
					</select> - <select class="form-select w-auto" id="dot_year" name="dot[year]">
						<option value="">&raquo;</option>';
					foreach (range(2013, $this->_now->format('Y')) as $i) {
						$this->content .= '<option value="' . $i . '"' . ($i == ($post['dot']['year'] ?? '') ? ' selected' : '') . '>' . $i . '</option>';
					}
					$this->content .= '
					</select></div>
					<span class="form-text' . ($this->_err('dot') ? ' text-danger' : '') . '">' . $this->_err('dot') . '</span>
				</div>
			</div>
			<div class="row g-2 mb-2">
				<div class="col-sm-2">
					<label for="amount" class="col-form-label">* ' . _('Amount') . '</label>
				</div>
				<div class="col-12 col-sm-6 col-md-8' . ($this->_err('amount') ? ' has-error' : '') . '">
					<input id="amount" name="amount" type="text" value="' . ($post['amount'] ?? '') . '" class="form-control" placeholder="' . _('Amount') . '">
					<span class="form-text' . ($this->_err('amount') ? ' text-danger' : '') . '">' . $this->_err('amount') . '</span>
				</div>
			</div>
			<div class="row g-2 mb-2">
				<div class="col-sm-2">
					<label for="description" class="col-form-label">* ' . _('Description') . '</label>
				</div>
				<div class="col-12 col-sm-6 col-md-8' . ($this->_err('description') ? ' has-error' : '') . '">
					<input id="description" name="description" type="text" value="' . ($post['description'] ?? '') . '" class="form-control" placeholder="' . _('Description') . '">
					<span class="form-text' . ($this->_err('description') ? ' text-danger' : '') . '">' . $this->_err('description') . '</span>
				</div>
			</div>
			<div class="mb-3">
				<button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk me-1" aria-hidden="true"></i>' . _('Save') . '</button>
				<button type="reset" class="btn btn-danger"><i class="fa-solid fa-rotate-left me-1" aria-hidden="true"></i>' . _('Reset') . '</button>
				<a href="' . Utilities::link_to('expenses') . '" class="btn btn-outline-secondary"><i class="fa-solid fa-arrow-left me-1" aria-hidden="true"></i>' . _('Back') . '</a>
			</div>
		</form>';
	}

	private function _validate($post, $files) {
		$dot_error_messages = [];
		foreach (['year' => 'tahun', 'month' => 'bulan', 'day' => 'hari'] as $k => $v) {
			empty($post['dot'][$k]) && $dot_error_messages[] = "$v " . _('is blank');
		}
		if (empty($dot_error_messages) && !checkdate((int) $post['dot']['month'], (int) $post['dot']['day'], (int) $post['dot']['year'])) {
			$dot_error_messages[] = _('is invalid');
		}
		$dot_error_messages && $this->_error_messages['dot'] = join(', ', $dot_error_messages);
		if (empty($post['amount'])) {
			$this->_error_messages['amount'] = _('is blank');
		} else if (!is_numeric($post['amount'])) {
			$this->_error_messages['amount'] = _('is invalid');
		}
		empty($post['description']) && $this->_error_messages['description'] = _('is blank');
		$this->_error_messages && $this->_alert = Alert::danger(_('Record invalid'));
	}

	private function _prepare_data() {
		$stmt = $this->_db->prepare('SELECT * FROM expenses WHERE id = ?');
		$stmt->execute([$this->_param['id']]);
		return $stmt->fetchObject() ?: Utilities::redirect_to('404');
	}
}
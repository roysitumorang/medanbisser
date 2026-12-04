<?php

class Sessions extends Application {
	function new(array $get, array $post, array $files): void {
		!empty($_SESSION['user_id']) && Utilities::redirect_to('home');
		$this->_form($get, $post, $files);
	}

	function create(array $get, #[\SensitiveParameter] array $post, array $files): void {
		if (!empty($post['login']) && !empty($post['password'])) {
			$stmt = $this->_db->prepare('SELECT id, "hash" FROM users WHERE (id::text = ? OR email = ?) AND resign IS NULL');
			$stmt->execute([$post['login'], $post['login']]);
			$user = $stmt->fetchObject();
			if ($user && password_verify((string) $post['password'], rtrim((string) $user->hash))) {
				session_regenerate_id(true);
				$_SESSION['user_id'] = $user->id;
				$this->_db->prepare('UPDATE users SET last_login = ? WHERE id = ?')->execute([$this->_now->format('Y-m-d H:i:s'), $user->id]);
				Utilities::redirect_to('home');
			}
		}
		$this->_alert = Alert::danger(_('incorrect email and / or password, please try again'));
		$this->_form($get, $post, $files);
	}

	function destroy(array $get, array $post, array $files): void {
		$_SESSION = ['locale' => $_SESSION['locale'] ?? null];
		session_destroy();
		Utilities::redirect_to('home');
	}

	private function _form($get, $post, $files) {
		$this->content .=
		$this->_get_form_notification() .
		'<h1>&nbsp;</h1>
		<form action="' . Utilities::link_to('sessions/create') . '" method="POST" role="form" class="form-horizontal">
			<fieldset>
				<legend class="text-center"><i class="fa-solid fa-right-to-bracket me-1" aria-hidden="true"></i>' . _('Login') . '</legend>
				<div class="mb-3">
					<label for="login" class="col-6 col-md-4 col-form-label"><i class="fa-solid fa-user me-1" aria-hidden="true"></i>' . _('ID / Email') . '</label>
					<div class="col-6 col-md-4">
						<input id="login" name="login" type="text" value="' . htmlspecialchars((string) ($post['login'] ?? '')) . '" size="30" maxlength="30" class="form-control" placeholder="' . _('ID / Email') . '">
					</div>
				</div>
				<div class="mb-3">
					<label for="password" class="col-6 col-md-4 col-form-label"><i class="fa-solid fa-key me-1" aria-hidden="true"></i>Password</label>
					<div class="col-6 col-md-4">
						<input id="password" name="password" type="password" size="30" maxlength="30" class="form-control">
					</div>
				</div>
				<div class="mb-3">
					<div class="col-6 col-md-4">&nbsp;</div>
					<div class="col-6 col-md-4">
						<button type="submit" class="btn btn-primary"><i class="fa-solid fa-right-to-bracket me-1" aria-hidden="true"></i>' . _('Login') . '</button>
					</div>
				</div>
			</fieldset>
		</form>';
	}

	function show(array $get, array $post, array $files): void {
		$user = $this->_current_user();
		$last_login = new DateTime($user->last_login ?: 'now');
		$id = Utilities::pad_id($user->id);
		$this->content .=
			$this->_get_form_notification() .
			"<div class=\"table-responsive\"><table class=\"table align-middle table-striped table-hover table-sm\">
				<tbody>
					<tr>
						<td class=\"text-end\" style=\"vertical-align:middle\">&nbsp;</td>
						<td><img class=\"img-thumbnail\" src=\"/images/photos/" . (file_exists("images/photos/{$id}-sm.jpg") ? $id : 'anonymous') . "-md.jpg\" alt=\"$user->full_name\"></td>
					</tr>
					<tr>
						<td class=\"text-end\">" . _('ID') . "</td>
						<td>$id</td>
					</tr>
					<tr>
						<td class=\"text-end\" style=\"vertical-align:middle\">" . _('Name') . ' / ' . _('Alias') . "</td>
						<td>$user->full_name / $user->alias</td>
					</tr>
					<tr>
						<td class=\"text-end\">" . _('Place of Birth') . ' / ' . _('Date of Birth') . "</td>
						<td>$user->pob / " . ($user->dob ? $this->_date_formatter->format(new DateTime($user->dob)) : '-') . "</td>
					</tr>
					<tr>
						<td class=\"text-end\">" . _('Age') . "</td>
						<td>" . sprintf(ngettext('%d Year', '%d Years', $user->age), $user->age) . "</td>
					</tr>
					<tr>
						<td class=\"text-end\">" . _('KTP') . ' / ' . _('SIM') . ' / ' . _('NISN') . "</td>
						<td>$user->ktp_sim</td>
					</tr>
					<tr>
						<td class=\"text-end\">" . _('Occupation') . "</td>
						<td>$user->occupation</td>
					</tr>
					<tr>
						<td class=\"text-end\">" . _('Address'). "</td>
						<td>$user->full_address</td>
					</tr>
					<tr>
						<td class=\"text-end\">" . _('Email') . "</td>
						<td>$user->email</td>
					</tr>
					<tr>
						<td class=\"text-end\">" . _('Mobile Phone') . "</td>
						<td>$user->phone</td>
					</tr>
					<tr>
						<td class=\"text-end\">" . _('Forbiscom ID') . "</td>
						<td>$user->forbiscom_id</td>
					</tr>
					<tr>
						<td class=\"text-end\">" . _('Join') . ' / ' . _('Permanent') . "</td>
						<td>" . $this->_format_period($user->join) . ' / ' . ($this->_format_period($user->permanent) ?: '-') . "</td>
					</tr>
					<tr>
						<td class=\"text-end\">" . _('Cash Status') . "</td>
						<td>" . ($user->debt
							? _('Debt') . ' ' . sprintf(ngettext('%d Month', '%d Months', (int) $user->months_of_debt), $user->months_of_debt) . ' / ' . number_format((float) $user->debt)
							: _('Paid') . ' ' . _('up to') . ' ' . ($this->_format_period($user->last_pay_period) ?: '-') . ' / ' . number_format((float) $user->paid)) . "</td>
					</tr>
					<tr>
						<td class=\"text-end\">" . _('Role') . "</td>
						<td>$user->role</td>
					</tr>
					<tr>
						<td class=\"text-end\">" . _('Last Login') . "</td>
						<td>" . _('Date') . ' ' . $this->_date_formatter->format($last_login) . ' , ' . _('Hour') . ' ' . $last_login->format('H:i') . "</td>
					</tr>";
		if ($user->last_password_change) {
			$last_password_change = new DateTime($user->last_password_change);
			$this->content .= "
					<tr>
						<td class=\"text-end\">" . _('Last Password Change') . "</td>
						<td>" . _('Date') . ' ' . $this->_date_formatter->format($last_password_change) . ' , ' . _('Hour') . ' ' . $last_password_change->format('H:i') . "</td>
					</tr>";
		}

		$this->content .= "
				</tbody>
			</table></div>
			<div class=\"mb-3\">" .
				($this->_allowed_to_access_link('Sessions', 'update') ? "<a href=\"" . Utilities::link_to('sessions/mine/edit') . "\" class=\"btn btn-primary\"><i class=\"fa-solid fa-key me-1\" aria-hidden=\"true\"></i>" . _('Change Password') . "</a>" : '') .
			"</div>";
	}

	function edit(array $get, array $post, array $files): void {
		$this->_password_form($get, $post, $files);
	}

	private function _password_form($get, $post, $files) {
		$this->content .=
		$this->_get_form_notification() .
		'<h1>&nbsp;</h1>
		<form action="' . Utilities::link_to('sessions/mine/update') . '" method="POST" role="form" class="form-horizontal">
			<fieldset>
				<legend class="text-center"><h4><i class="fa-solid fa-circle-info me-1" aria-hidden="true"></i>' . _('To change your password, enter your current password and the new password') . '</h4></legend>
				<div class="mb-3">
					<label for="password" class="col-6 col-md-4 col-form-label">' . _('Current Password') . '</label>
					<div class="col-6 col-md-4' . ($this->_err('current_password') ? ' has-error' : '') . '">
						<input id="password" name="current_password" type="password" size="30" maxlength="30" class="form-control">
						<span class="form-text' . ($this->_err('current_password') ? ' text-danger' : '') . '">' . $this->_err('current_password') . '</span>
					</div>
				</div>
				<div class="mb-3">
					<label for="password" class="col-6 col-md-4 col-form-label">' . _('New Password') . '</label>
					<div class="col-6 col-md-4' . ($this->_err('new_password') ? ' has-error' : '') . '">
						<input id="password" name="new_password" type="password" size="30" maxlength="30" class="form-control">
						<span class="form-text' . ($this->_err('new_password') ? ' text-danger' : '') . '">' . $this->_err('new_password') . '</span>
					</div>
				</div>
				<div class="mb-3">
					<label for="password" class="col-6 col-md-4 col-form-label">' . _('Password Confirmation') . '</label>
					<div class="col-6 col-md-4' . ($this->_err('confirm_new_password') ? ' has-error' : '') . '">
						<input id="password" name="confirm_new_password" type="password" size="30" maxlength="30" class="form-control">
						<span class="form-text' . ($this->_err('confirm_new_password') ? ' text-danger' : '') . '">' . $this->_err('confirm_new_password') . '</span>
					</div>
				</div>
				<div class="mb-3">
					<div class="col-6 col-md-4">&nbsp;</div>
					<div class="col-6 col-md-4">
						<button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk me-1" aria-hidden="true"></i>' . _('Save') . '</button>
					</div>
				</div>
			</fieldset>
		</form>';
	}

	function update(array $get, #[\SensitiveParameter] array $post, array $files): void {
		$user = $this->_current_user();
		if (empty($post['new_password'])) {
			$this->_error_messages['new_password'] = _('is blank');
		} else if (!preg_match('/^(?=.*\d)(?=.*[a-z])(?=.*[A-Z]).{8,}$/', $post['new_password'])) {
			$this->_error_messages['new_password'] = _('minimum 8 characters; consists of small letters (a-z), capital letters (A-Z) and digits (0-9)');
		}
		if (empty($post['confirm_new_password'])) {
			$this->_error_messages['confirm_new_password'] = _('is blank');
		}
		if (!empty($post['new_password']) && !empty($post['confirm_new_password']) && $post['new_password'] <> $post['confirm_new_password']) {
			$this->_error_messages['confirm_new_password'] = _('must match the new password');
		}
		if (empty($post['current_password'])) {
			$this->_error_messages['current_password'] = _('is blank');
		} else if (!password_verify((string) $post['current_password'], rtrim((string) $user->hash))) {
			$this->_error_messages['current_password'] = _('is wrong');
		} else if (empty($this->_error_messages['new_password']) && empty($this->_error_messages['confirm_new_password'])) {
			if (password_verify((string) $post['new_password'], rtrim((string) $user->hash))) {
				$this->_error_messages['new_password'] = _('you cannot reuse a previous password');
			} else {
				parent::_db_update('users', ['hash' => Utilities::encrypt_password($post['new_password'])
					, 'last_password_change' => $this->_now->format('Y-m-d H:i:s')
					, 'id' => $user->id]);
				$this->_db->exec('REFRESH MATERIALIZED VIEW mv_users');
				$this->_alert = Alert::success(_('Password changed successfully, please logout and login to apply the new password'));
				Utilities::redirect_to('sessions/mine');
			}
		}
		$this->_alert = Alert::danger(_('Password changed unsuccessfully'));
		$this->_password_form($get, $post, $files);
	}

	private function _current_user() {
		$stmt = $this->_db->prepare('SELECT * FROM mv_users WHERE id = ?');
		$stmt->execute([$_SESSION['user_id'] ?? 0]);
		return $stmt->fetchObject() ?: Utilities::redirect_to('sessions/new');
	}
}
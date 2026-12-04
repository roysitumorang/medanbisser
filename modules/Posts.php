<?php

class Posts extends Application {
	function __construct(PDO $db, array $route) {
		parent::__construct($db, $route);
		$this->_order_fields = $this->_cached('posts_order_fields', fn() => ['Tanggal' => 'id DESC']);
	}

	#[\Override]
	function index(array $get, array $post, array $files): void {
		parent::index($get, $post, $files);
		$params = [];
		if (!empty($_SESSION['user_id'])) {
			$this->_query .= ' JOIN mv_users u ON r.id = u.role_id WHERE u.id = ?';
			$params[] = $_SESSION['user_id'];
		} else {
			$this->_query .= " WHERE r.name = 'Anonymous'";
		}
		$this->_query .= ' AND p.id NOT IN(4, 5)';
		if (!empty($get['q'])) {
			$q = sprintf('%%%s%%', $get['q']);
			array_push($params, $q, $q);
			$this->_query .= ' AND (p.title LIKE ? OR p.body LIKE ?)';
		}
		$this->_paginate($get, Utilities::link_to('posts'), $params, 'p.id, p.title, p.url_alias, c.full_name AS created_by, p.created_at, m.full_name AS modified_by, p.modified_at');
		$this->content .= $this->_page_header('list', ngettext('Post', 'Posts', 2), $this->_search_form(Utilities::link_to('posts'), $get, _('Search'),
				$this->_allowed_to_access_link('Posts', 'new') ? $this->_button_link(Utilities::link_to('posts/new'), 'plus', _('New'), 'primary') : '')) .
			$this->_pagination .
			'<div class="table-responsive"><table class="table align-middle table-striped table-hover table-sm">
				<thead>
					<tr>
						<th class="text-center">' . _('Date') . '</th>
						<th class="text-center">' . _('Title') . '</th>
						<th class="text-center">' . _('Hits') . '</th>
						<th class="text-center">#</th>
					</tr>
				</thead>
				<tbody>';

		foreach ($this->_rows as $row) {
			$this->content .= "
					<tr title='Dibuat oleh $row->created_by tanggal " . $this->_date_formatter->format(new DateTime($row->created_at)) . ($row->modified_by ? ", diupdate oleh $row->modified_by tanggal " . $this->_date_formatter->format(new DateTime($row->modified_at)) : '') . "'>
						<td class=\"text-center\">" . $this->_date_formatter->format(new DateTime($row->created_at)) . "</td>
						<td>$row->title</td>
						<td class=\"text-center\">" . $this->_scalar('SELECT SUM(hits) FROM post_access_logs WHERE post_id = ?', [$row->id]) . "</td>
						<td class=\"text-center\">
							<a href=\"" . Utilities::link_to($row->url_alias) . "\" class=\"btn btn-sm btn-outline-primary text-nowrap\"><i class=\"fa-solid fa-angles-right me-1\" aria-hidden=\"true\"></i>" . _('Show') . "</a>
						</td>
					</tr>";
		}

		$this->content .=<<<CONTENT
				</tbody>
			</table></div>
			$this->_pagination
CONTENT;
	}

	function show(array $get, array $post, array $files): void {
		$post = $this->_prepare_data();
		if (!in_array($post->id, [4, 5])) {
			$stmt = $this->_db->prepare('INSERT INTO post_access_logs (post_id, user_id, hits, created_by, created_ip, created_at) VALUES (:post_id, :user_id, 1, :by, :ip, :at) ON CONFLICT (post_id, user_id) DO UPDATE SET hits = post_access_logs.hits + 1, modified_by = :by, modified_ip = :ip, modified_at = :at');
			$stmt->execute([
				':by'      => $_SESSION['user_id'] ?? null,
				':ip'      => Utilities::get_real_ip_address(),
				':at'      => $this->_now->format('Y-m-d H:i:s'),
				':post_id' => $post->id,
				':user_id' => $_SESSION['user_id'] ?? null,
			]);
		}
		$menu = '';
		if (!empty($_SESSION['user_id'])) {
			$menu = "<div class=\"mb-3\">" .
					($this->_allowed_to_access_link('Posts', 'edit') ? "<a href=\"" . Utilities::link_to("posts/$post->id/edit") . "\" class=\"btn btn-primary\"><i class=\"fa-solid fa-pen-to-square me-1\" aria-hidden=\"true\"></i>" . _('Edit') . "</a>" : '') .
					"<a href=\"" . Utilities::link_to('posts') . "\" class=\"btn btn-outline-secondary\"><i class=\"fa-solid fa-arrow-left me-1\" aria-hidden=\"true\"></i>" . _('Back') . "</a>
				</div>";
		}
		$body = $post->body;
		if (preg_match_all('/{{(?P<url>[^}]+)}}/', $post->body, $matches)) {
			foreach ($matches[0] as $k => $match) {
				$body = str_replace($match, Utilities::link_to($matches['url'][$k]), $body);
			}
		}
		$this->content .= "<h2 class=\"h3 my-3\">$post->title</h2>$menu<div class=\"ck-content mb-3\">$body</div>$menu";
	}

	function new(array $get, array $post, array $files): void {
		$this->_form($get, $post, Utilities::link_to('posts/create'));
	}

	function create(array $get, array $post, array $files): void {
		$this->_validate($post, $files);
		if (empty($this->_error_messages)) {
			// Without an alias the post gets a dated slug; both live in url_alias (posts has no slug column).
			$post['slug'] = $this->_now->format('Y/m/d') . '/' . Utilities::slugify($post['title']);
			$post['url_alias'] = ($post['alias'] ?? '') ?: $post['slug'];
			$id = parent::_db_insert('posts', $post);
			parent::_db_insert('post_permissions', ['post_id' => $id, 'role_id' => '1']);
			$this->_alert = Alert::success(_('Post successfully created'));
			Utilities::redirect_to(($post['alias'] ?? '') ?: $post['slug']);
		}
		$this->_alert = Alert::danger(_('Record invalid'));
		$this->_form($get, $post, Utilities::link_to('posts/create'));
	}

	function edit(array $get, array $post, array $files): void {
		$content = $this->_prepare_data();
		foreach ($content as $k => $v) {
			!isset($post[$k]) && $post[$k] = $v;
		}
		$post['alias'] ??= $content->url_alias;
		$this->_form($get, $post, Utilities::link_to("posts/$content->id/update"));
	}

	function update(array $get, array $post, array $files): void {
		$content = $this->_prepare_data();
		$this->_validate($post, $files);
		if ($this->_error_messages) {
			$this->_alert = Alert::danger(_('Record invalid'));
			$this->_form($get, $post, Utilities::link_to("posts/$content->id/update"));
			return;
		}
		$post['url_alias'] = ($post['alias'] ?? '') ?: null;
		parent::_db_update('posts', $post);
		$this->_alert = Alert::success(_('Post successfully updated'));
		Utilities::redirect_to(($post['alias'] ?? '') ?: ($content->url_alias ?: 'posts'));
	}

	private function _form($get, $post, $action) {
		$this->content .=
		$this->_page_header('file-lines', ngettext('Post', 'Posts', 1)) .
		$this->_get_form_notification() .
		'<form action="' . $action . '" method="POST" enctype="multipart/form-data" role="form">
			<input type="hidden" name="id" value="' . $this->_param['id'] . '">
			<div class="mb-3">
				<div class="col-sm' . ($this->_err('title') ? ' has-error' : '') . '">
					<label for="title" class="col-form-label">* ' . _('Title') . '</label>
				</div>
				<div class="col-sm' . ($this->_err('title') ? ' has-error' : '') . '">
					<input type="text" class="form-control" id="title" name="title" placeholder="' . _('Title') . '" value="' . ($post['title'] ?? '') . '" size="140">
					<span class="form-text' . ($this->_err('title') ? ' text-danger' : '') . '">' . $this->_err('title') . '</span>
				</div>
			</div>
			<div class="mb-3">
				<div class="col-sm' . ($this->_err('alias') ? ' has-error' : '') . '">
					<label for="alias" class="col-form-label">' . _('URL Alias') . '</label>
				</div>
				<div class="col-sm' . ($this->_err('alias') ? ' has-error' : '') . '">
					<input type="text" class="form-control" id="alias" name="alias" placeholder="' . _('URL Alias') . '" value="' . ($post['alias'] ?? '') . '" size="140">
					<span class="form-text' . ($this->_err('alias') ? ' text-danger' : '') . '">' . $this->_err('alias') . '</span>
				</div>
			</div>
			<div class="mb-3">
				<div class="col-sm' . ($this->_err('body') ? ' has-error' : '') . '">
					<label for="content" class="col-form-label">* ' . _('Body') . '</label>
				</div>
				<div class="col-sm' . ($this->_err('body') ? ' has-error' : '') . '">
					<textarea id="content" name="body" class="form-control" rows="15" data-editor="ckeditor" placeholder="' . _('Body') . '">' . ($post['body'] ?? '') . '</textarea>
					<span class="form-text' . ($this->_err('body') ? ' text-danger' : '') . '">' . $this->_err('body') . '</span>
				</div>
			</div>
			<div class="mb-3">
				<button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk me-1" aria-hidden="true"></i>Simpan</button>
				<button type="reset" class="btn btn-danger"><i class="fa-solid fa-rotate-left me-1" aria-hidden="true"></i>Reset</button>
				<a href="' . Utilities::link_to('posts') . '" class="btn btn-outline-secondary"><i class="fa-solid fa-arrow-left me-1" aria-hidden="true"></i>' . _('Back') . '</a>
			</div>
		</form>';

	}

	private function _validate($post, $files) {
		foreach (['title', 'body'] as $item) {
			empty($post[$item]) && $this->_error_messages[$item] = _('is blank');
		}
		!empty($post['alias']) && !$this->_unique('posts', 'url_alias', $post['alias']) && $this->_error_messages['alias'] = _('is taken');
		$this->_error_messages && $this->_alert = Alert::danger(_('Record invalid'));
	}

	private function _prepare_data() {
		$query = 'SELECT * FROM posts WHERE ';
		$param = [];
		if ($this->_param['alias']) {
			$query .= 'url_alias = ?';
			$param[] = $this->_param['alias'];
		} else if ($this->_param['slug']) {
			$query .= 'url_alias = ?';
			$param[] = $this->_param['slug'];
		} else if ($this->_param['id']) {
			$query .= 'id = ?';
			$param[] = $this->_param['id'];
		} else {
			Utilities::redirect_to(404);
		}
		$stmt = $this->_db->prepare($query);
		$stmt->execute($param);
		$post = $stmt->fetchObject();
		$post || Utilities::redirect_to(404);
		$this->_scalar('SELECT COUNT(1) FROM post_permissions p JOIN roles r ON p.role_id = r.id WHERE r.name = ? AND p.post_id = ?', [ROLE->value, $post->id]) || Utilities::redirect_to(403);
		return $post;
	}
}
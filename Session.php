<?php

/**
 * PostgreSQL-backed session handler.
 *
 * Implements all three handler interfaces. PHP 8.6 enables session.use_strict_mode by default
 * and warns about handlers that lack validateId()/updateTimestamp(); PHP 9.0 will require them.
 */
class Session implements SessionHandlerInterface, SessionIdInterface, SessionUpdateTimestampHandlerInterface {
	function __construct(private readonly PDO $_db) {
		// Session writing is flushed by the shutdown function registered in index.php.
		session_set_save_handler($this, false);
	}

	#[\Override]
	function open(string $path, string $name): bool { return true; }

	#[\Override]
	function close(): bool { return true; }

	#[\Override]
	function read(string $id): string|false {
		$stmt = $this->_db->prepare('SELECT data FROM sessions WHERE id = ?');
		$stmt->execute([$id]);
		return (string) $stmt->fetchColumn();
	}

	#[\Override]
	function write(string $id, string $data): bool {
		$stmt = $this->_db->prepare('INSERT INTO sessions (id, user_id, ip, data, last_modified) VALUES (:id, :user_id, :ip, :data, :last_modified) ON CONFLICT (id) DO UPDATE SET user_id = :user_id, ip = :ip, data = :data, last_modified = :last_modified');
		return $stmt->execute([
			':id'            => $id,
			':user_id'       => $_SESSION['user_id'] ?? null,
			':ip'            => Utilities::get_real_ip_address(),
			':data'          => $data,
			':last_modified' => time(),
		]);
	}

	#[\Override]
	function destroy(string $id): bool {
		return $this->_db->prepare('DELETE FROM sessions WHERE id = ?')->execute([$id]);
	}

	#[\Override]
	function gc(int $max_lifetime): int|false {
		$stmt = $this->_db->prepare('DELETE FROM sessions WHERE last_modified + ? < ?');
		return $stmt->execute([$max_lifetime, time()]) ? $stmt->rowCount() : false;
	}

	#[\Override]
	function create_sid(): string {
		return bin2hex(random_bytes(16));
	}

	/** Strict mode: only accept session IDs this application issued and still stores. */
	#[\Override]
	function validateId(string $id): bool {
		if (!preg_match('/^[0-9a-f]{32}$/', $id)) {
			return false;
		}
		$stmt = $this->_db->prepare('SELECT 1 FROM sessions WHERE id = ?');
		$stmt->execute([$id]);
		return (bool) $stmt->fetchColumn();
	}

	/** Called instead of write() when session.lazy_write is on and the data did not change. */
	#[\Override]
	function updateTimestamp(string $id, string $data): bool {
		$stmt = $this->_db->prepare('UPDATE sessions SET ip = ?, last_modified = ? WHERE id = ?');
		$stmt->execute([Utilities::get_real_ip_address(), time(), $id]);
		// The row can be missing (e.g. collected by gc mid-request); fall back to a full write.
		return $stmt->rowCount() > 0 || $this->write($id, $data);
	}
}

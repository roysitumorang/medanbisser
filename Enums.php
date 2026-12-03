<?php

/** A user's role, matching roles.name in the database. */
enum Role: string {
	case Admin     = 'Admin';
	case Anggota   = 'Anggota';
	case Anonymous = 'Anonymous';
	case Bendahara = 'Bendahara';
	case Pengurus  = 'Pengurus';

	/** Resolves a role name from the database; unknown names get no more access than a visitor. */
	static function fromName(string|false|null $name): self {
		return self::tryFrom((string) $name) ?? self::Anonymous;
	}

	/** @return array<string, list<string>> controller => allowed methods */
	function permissions(): array {
		return match ($this) {
			self::Anonymous => [
				'Home'     => ['index', 'search'],
				'Sessions' => ['new', 'create'],
				'Posts'    => ['index', 'show'],
			],
			self::Admin => [
				'Home'           => ['index', 'search'],
				'Sessions'       => ['show', 'destroy', 'edit', 'update'],
				'Posts'          => ['index', 'show', 'new', 'create', 'edit', 'update', 'destroy'],
				'Users'          => ['index', 'show', 'new', 'create', 'edit', 'update', 'destroy'],
				'Monthly_Cashes' => ['index', 'new', 'create'],
				'Expenses'       => ['index', 'new', 'create', 'edit', 'update', 'destroy'],
				'Meetups'        => ['index', 'new', 'create'],
			],
			self::Anggota => [
				'Home'           => ['index', 'search'],
				'Sessions'       => ['show', 'destroy', 'edit', 'update'],
				'Posts'          => ['index', 'show'],
				'Users'          => ['index', 'show'],
				'Monthly_Cashes' => ['index'],
				'Expenses'       => ['index'],
				'Meetups'        => ['index'],
			],
			self::Bendahara => [
				'Home'           => ['index', 'search'],
				'Sessions'       => ['show', 'destroy', 'edit', 'update'],
				'Posts'          => ['index', 'show'],
				'Users'          => ['index', 'show'],
				'Monthly_Cashes' => ['index', 'new', 'create'],
				'Expenses'       => ['index', 'new', 'create', 'edit', 'update'],
				'Meetups'        => ['index'],
			],
			self::Pengurus => [
				'Home'           => ['index', 'search'],
				'Sessions'       => ['show', 'destroy', 'edit', 'update'],
				'Posts'          => ['index', 'show', 'new', 'create', 'edit', 'update'],
				'Users'          => ['index', 'show', 'new', 'create', 'edit', 'update'],
				'Monthly_Cashes' => ['index', 'new', 'create'],
				'Expenses'       => ['index', 'new', 'create', 'edit', 'update'],
				'Meetups'        => ['index', 'new', 'create'],
			],
		};
	}

	function can(string $controller, string $method = 'index'): bool {
		return in_array($method, $this->permissions()[$controller] ?? [], true);
	}
}

/** Bootstrap alert styles. */
enum AlertType: string {
	case Success = 'success';
	case Info    = 'info';
	case Warning = 'warning';
	case Danger  = 'danger';
}

/** A one-shot message shown after a redirect (stored in the session). */
final readonly class Alert {
	function __construct(
		public AlertType $type,
		public string $message,
	) { }

	static function success(string $message): self { return new self(AlertType::Success, $message); }

	static function danger(string $message): self { return new self(AlertType::Danger, $message); }
}

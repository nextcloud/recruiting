<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Recruiting\Controller;

use OCA\Recruiting\AuditLog\AuditLogger;
use OCA\Recruiting\AuditLog\Operation;
use OCA\Recruiting\Exception\ValidationException;
use OCA\Recruiting\Service\ConfigService;
use OCA\Recruiting\Service\IngestionService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\DataResponse;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;

/**
 * Instance-wide configuration. All endpoints are admin-only (no
 * NoAdminRequired attribute).
 */
class SettingsController extends Controller {
	use ApiControllerTrait;

	public function __construct(
		string $appName,
		IRequest $request,
		private ConfigService $config,
		private IngestionService $ingestion,
		private IGroupManager $groupManager,
		private IL10N $l10n,
		private AuditLogger $auditLogger,
	) {
		parent::__construct($appName, $request);
	}

	public function get(): DataResponse {
		return $this->handle(fn () => $this->settingsPayload());
	}

	public function update(): DataResponse {
		return $this->handle(function () {
			$params = $this->request->getParams();
			$changed = [];
			try {
				if (array_key_exists('hrGroup', $params)) {
					$gid = (string)$params['hrGroup'];
					if ($gid !== '' && !$this->groupManager->groupExists($gid)) {
						throw new ValidationException($this->l10n->t('This group does not exist'));
					}
					$this->config->setHrGroup($gid);
					$changed[] = 'hrGroup';
				}
				if (array_key_exists('senderName', $params)) {
					$this->config->setSenderName(trim((string)$params['senderName']));
					$changed[] = 'senderName';
				}
				if (array_key_exists('senderEmail', $params)) {
					$email = trim((string)$params['senderEmail']);
					if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
						throw new ValidationException($this->l10n->t('The sender address is invalid'));
					}
					$this->config->setSenderEmail($email);
					$changed[] = 'senderEmail';
				}
				if (array_key_exists('retentionDays', $params)) {
					$this->config->setRetentionDays((int)$params['retentionDays']);
					$changed[] = 'retentionDays';
				}
				if (array_key_exists('triageRetentionDays', $params)) {
					$this->config->setTriageRetentionDays((int)$params['triageRetentionDays']);
					$changed[] = 'triageRetentionDays';
				}
				if (array_key_exists('poolRetentionMonths', $params)) {
					$this->config->setPoolRetentionMonths((int)$params['poolRetentionMonths']);
					$changed[] = 'poolRetentionMonths';
				}
				if (array_key_exists('autoAckDailyCap', $params)) {
					$this->config->setAutoAckDailyCap((int)$params['autoAckDailyCap']);
					$changed[] = 'autoAckDailyCap';
				}
				if (array_key_exists('referralsEnabled', $params)) {
					$this->config->setReferralsEnabled((bool)$params['referralsEnabled']);
					$changed[] = 'referralsEnabled';
				}
				if (array_key_exists('imapEnabled', $params)) {
					$this->config->setImapEnabled((bool)$params['imapEnabled']);
					$changed[] = 'imapEnabled';
				}
				if (array_key_exists('imapHost', $params)) {
					$this->config->setImapConfig(
						(string)($params['imapHost'] ?? ''),
						max(1, min(65535, (int)($params['imapPort'] ?? 993))),
						(string)($params['imapSecurity'] ?? 'ssl'),
						(string)($params['imapUser'] ?? ''),
						// null = unchanged; the UI sends the field only when edited
						array_key_exists('imapPassword', $params) ? (string)$params['imapPassword'] : null,
					);
					array_push($changed, 'imapHost', 'imapPort', 'imapSecurity', 'imapUser');
					if (array_key_exists('imapPassword', $params)) {
						$changed[] = 'imapPassword';
					}
				}
			} finally {
				// Settings saved before a validation error stay saved, so they are logged too
				if ($changed !== []) {
					$this->auditLogger->log(Operation::SettingsUpdated, 'Recruiting settings were changed: %s', [
						'keys' => implode(', ', $changed),
					]);
				}
			}
			return $this->settingsPayload();
		});
	}

	public function testImap(): DataResponse {
		return $this->handle(function () {
			$params = $this->request->getParams();
			$stored = $this->config->getImapConfig();
			$password = array_key_exists('imapPassword', $params) && (string)$params['imapPassword'] !== ''
				? (string)$params['imapPassword']
				: $stored['password'];
			try {
				$this->ingestion->testConnection(
					(string)($params['imapHost'] ?? $stored['host']),
					max(1, min(65535, (int)($params['imapPort'] ?? $stored['port']))),
					(string)($params['imapSecurity'] ?? $stored['security']),
					(string)($params['imapUser'] ?? $stored['user']),
					$password,
				);
			} catch (\Exception $e) {
				throw new ValidationException($e->getMessage());
			}
			return ['ok' => true];
		});
	}

	public function groups(): DataResponse {
		return $this->handle(function () {
			$groups = [];
			foreach ($this->groupManager->search('') as $group) {
				$groups[] = ['gid' => $group->getGID(), 'displayName' => $group->getDisplayName()];
			}
			return $groups;
		});
	}

	private function settingsPayload(): array {
		$imap = $this->config->getImapConfig();
		return [
			'hrGroup' => $this->config->getHrGroup(),
			'senderName' => $this->config->getSenderName(),
			'senderEmail' => $this->config->getSenderEmail(),
			'retentionDays' => $this->config->getRetentionDays(),
			'triageRetentionDays' => $this->config->getTriageRetentionDays(),
			'poolRetentionMonths' => $this->config->getPoolRetentionMonths(),
			'autoAckDailyCap' => $this->config->getAutoAckDailyCap(),
			'referralsEnabled' => $this->config->isReferralsEnabled(),
			'imapEnabled' => $this->config->isImapEnabled(),
			'imapHost' => $imap['host'],
			'imapPort' => $imap['port'],
			'imapSecurity' => $imap['security'],
			'imapUser' => $imap['user'],
			'imapPasswordSet' => $imap['password'] !== '',
		];
	}
}

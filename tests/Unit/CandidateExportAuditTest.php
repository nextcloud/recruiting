<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Recruiting\Tests\Unit;

use OCA\Recruiting\AuditLog\AuditLogger;
use OCA\Recruiting\AuditLog\Operation;
use OCA\Recruiting\Controller\CandidateController;
use OCA\Recruiting\Db\Candidate;
use OCA\Recruiting\Exception\NotPermittedException;
use OCA\Recruiting\Service\BulkRejectService;
use OCA\Recruiting\Service\CandidateService;
use OCA\Recruiting\Service\ExportService;
use OCA\Recruiting\Service\PermissionService;
use OCA\Recruiting\Service\PoolService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The GDPR data export is audit logged once the ZIP was built.
 */
class CandidateExportAuditTest extends TestCase {
	private CandidateService&MockObject $candidates;
	private ExportService&MockObject $export;
	private PermissionService&MockObject $permissions;
	private AuditLogger&MockObject $auditLogger;
	private CandidateController $controller;
	private ?string $zip = null;

	protected function setUp(): void {
		$this->candidates = $this->createMock(CandidateService::class);
		$this->export = $this->createMock(ExportService::class);
		$this->permissions = $this->createMock(PermissionService::class);
		$this->auditLogger = $this->createMock(AuditLogger::class);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('hr');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$this->controller = new CandidateController(
			'recruiting',
			$this->createMock(IRequest::class),
			$this->candidates,
			$this->export,
			$this->createMock(PoolService::class),
			$this->permissions,
			$this->createMock(BulkRejectService::class),
			$session,
			$this->auditLogger,
		);
	}

	protected function tearDown(): void {
		if ($this->zip !== null) {
			@unlink($this->zip);
		}
	}

	public function testExportIsAuditLogged(): void {
		$candidate = new Candidate();
		$candidate->setId(5);
		$this->candidates->method('find')->with(5)->willReturn($candidate);
		$this->zip = (string)tempnam(sys_get_temp_dir(), 'recruiting-export');
		$this->export->method('buildZip')->with($candidate)->willReturn(['path' => $this->zip, 'name' => 'candidate-5.zip']);
		$this->auditLogger->expects($this->once())->method('log')
			->with(Operation::CandidateExported, 'Candidate %s was exported', ['candidateId' => 5]);

		$this->assertInstanceOf(DataDownloadResponse::class, $this->controller->export(5));
	}

	public function testRefusedExportIsNotAuditLogged(): void {
		$this->permissions->method('assertRecruiter')->willThrowException(new NotPermittedException('Recruiter access required'));
		$this->export->expects($this->never())->method('buildZip');
		$this->auditLogger->expects($this->never())->method('log');

		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller->export(5)->getStatus());
	}
}

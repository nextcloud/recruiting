<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Recruiting\Tests\Unit;

use OCA\Recruiting\AuditLog\AuditLogger;
use OCA\Recruiting\AuditLog\Operation;
use OCA\Recruiting\Controller\DocumentController;
use OCA\Recruiting\Db\Candidate;
use OCA\Recruiting\Db\Document;
use OCA\Recruiting\Db\DocumentMapper;
use OCA\Recruiting\Exception\NotPermittedException;
use OCA\Recruiting\Service\CandidateService;
use OCA\Recruiting\Service\DocumentService;
use OCA\Recruiting\Service\PermissionService;
use OCA\Recruiting\Service\TimelineService;
use OCP\AppFramework\Http;
use OCP\Files\IMimeTypeDetector;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Deleting a candidate's document leaves no trace in the app, so it is audit logged.
 */
class DocumentDeleteAuditTest extends TestCase {
	private DocumentService&MockObject $documents;
	private PermissionService&MockObject $permissions;
	private AuditLogger&MockObject $auditLogger;
	private Document $document;
	private DocumentController $controller;

	protected function setUp(): void {
		$this->documents = $this->createMock(DocumentService::class);
		$this->permissions = $this->createMock(PermissionService::class);
		$this->auditLogger = $this->createMock(AuditLogger::class);

		$this->document = new Document();
		$this->document->setId(11);
		$this->document->setCandidateId(5);
		$documentMapper = $this->createMock(DocumentMapper::class);
		$documentMapper->method('find')->with(11)->willReturn($this->document);

		$candidate = new Candidate();
		$candidate->setId(5);
		$candidates = $this->createMock(CandidateService::class);
		$candidates->method('find')->with(5)->willReturn($candidate);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('manager');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$this->controller = new DocumentController(
			'recruiting',
			$this->createMock(IRequest::class),
			$this->documents,
			$documentMapper,
			$candidates,
			$this->permissions,
			$this->createMock(TimelineService::class),
			$this->createMock(IMimeTypeDetector::class),
			$session,
			$this->auditLogger,
		);
	}

	public function testDeletionIsAuditLogged(): void {
		$this->documents->expects($this->once())->method('delete')->with($this->document);
		$this->auditLogger->expects($this->once())->method('log')
			->with(Operation::DocumentDeleted, 'Document %s of candidate %s was deleted', ['documentId' => 11, 'candidateId' => 5]);

		$this->assertSame(Http::STATUS_OK, $this->controller->destroy(11)->getStatus());
	}

	public function testRefusedDeletionIsNotAuditLogged(): void {
		$this->permissions->method('assertCanManageCandidate')->willThrowException(new NotPermittedException('no'));
		$this->documents->expects($this->never())->method('delete');
		$this->auditLogger->expects($this->never())->method('log');

		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller->destroy(11)->getStatus());
	}
}

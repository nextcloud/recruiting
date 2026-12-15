<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Recruiting\Tests\Unit;

use OCA\Recruiting\AuditLog\AuditLogger;
use OCA\Recruiting\AuditLog\Operation;
use OCA\Recruiting\Db\Assignment;
use OCA\Recruiting\Db\AssignmentMapper;
use OCA\Recruiting\Db\Candidate;
use OCA\Recruiting\Db\CandidateMapper;
use OCA\Recruiting\Db\TeamMember;
use OCA\Recruiting\Db\VoteMapper;
use OCA\Recruiting\Exception\NotPermittedException;
use OCA\Recruiting\Exception\ValidationException;
use OCA\Recruiting\Service\ActivityPublisher;
use OCA\Recruiting\Service\NotificationService;
use OCA\Recruiting\Service\PermissionService;
use OCA\Recruiting\Service\ScreeningService;
use OCA\Recruiting\Service\TimelineService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IL10N;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Screener assignments grant access to a candidate, so they are audit logged.
 */
class ScreeningServiceTest extends TestCase {
	private CandidateMapper&MockObject $candidateMapper;
	private AssignmentMapper&MockObject $assignmentMapper;
	private PermissionService&MockObject $permissions;
	private AuditLogger&MockObject $auditLogger;
	private ScreeningService $service;

	protected function setUp(): void {
		$this->candidateMapper = $this->createMock(CandidateMapper::class);
		$this->assignmentMapper = $this->createMock(AssignmentMapper::class);
		$this->permissions = $this->createMock(PermissionService::class);
		$this->auditLogger = $this->createMock(AuditLogger::class);

		$candidate = new Candidate();
		$candidate->setId(5);
		$candidate->setOpeningId(7);
		$this->candidateMapper->method('find')->with(5)->willReturn($candidate);

		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new \DateTime());
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []) => vsprintf($text, $params));

		$this->service = new ScreeningService(
			$this->candidateMapper,
			$this->assignmentMapper,
			$this->createMock(VoteMapper::class),
			$this->permissions,
			$this->createMock(TimelineService::class),
			$this->createMock(NotificationService::class),
			$this->createMock(ActivityPublisher::class),
			$time,
			$l10n,
			$this->auditLogger,
		);
	}

	public function testEachNewScreenerIsAuditLogged(): void {
		$this->assignmentMapper->method('findAssignment')->willReturnCallback(
			static fn (int $candidateId, string $uid) => $uid === 'bob' ? new Assignment() : null,
		);
		$this->permissions->method('roleForOpening')->willReturn(TeamMember::ROLE_INTERVIEWER);
		$logged = [];
		$this->auditLogger->expects($this->exactly(2))->method('log')
			->willReturnCallback(function (Operation $operation, string $message, array $parameters) use (&$logged): void {
				$this->assertSame(Operation::ScreenerAssigned, $operation);
				$this->assertSame('User %s was assigned as screener of candidate %s', $message);
				$logged[] = $parameters;
			});

		$this->service->assign('hr', 5, ['alice', 'bob', 'carol', 'alice']);

		$this->assertSame([
			['uid' => 'alice', 'candidateId' => 5],
			['uid' => 'carol', 'candidateId' => 5],
		], $logged);
	}

	public function testRefusedAssignmentIsNotAuditLogged(): void {
		$this->permissions->method('assertCanManageCandidate')->willThrowException(new NotPermittedException('no'));
		$this->assignmentMapper->expects($this->never())->method('insert');
		$this->auditLogger->expects($this->never())->method('log');

		$this->expectException(NotPermittedException::class);
		$this->service->assign('observer', 5, ['alice']);
	}

	public function testScreenerOutsideTheTeamIsNotAuditLogged(): void {
		$this->permissions->method('roleForOpening')->willReturn(TeamMember::ROLE_OBSERVER);
		$this->auditLogger->expects($this->never())->method('log');

		$this->expectException(ValidationException::class);
		$this->service->assign('hr', 5, ['alice']);
	}

	public function testRemovingAScreenerIsAuditLogged(): void {
		$assignment = new Assignment();
		$this->assignmentMapper->method('findAssignment')->with(5, 'alice')->willReturn($assignment);
		$this->assignmentMapper->expects($this->once())->method('delete')->with($assignment);
		$this->auditLogger->expects($this->once())->method('log')
			->with(Operation::ScreenerUnassigned, 'User %s was removed as screener of candidate %s', ['uid' => 'alice', 'candidateId' => 5]);

		$this->service->unassign('hr', 5, 'alice');
	}

	public function testRemovingAnAbsentScreenerIsNotAuditLogged(): void {
		$this->assignmentMapper->method('findAssignment')->willReturn(null);
		$this->auditLogger->expects($this->never())->method('log');

		$this->service->unassign('hr', 5, 'alice');
	}

	public function testRefusedRemovalIsNotAuditLogged(): void {
		$this->permissions->method('assertCanManageCandidate')->willThrowException(new NotPermittedException('no'));
		$this->assignmentMapper->expects($this->never())->method('delete');
		$this->auditLogger->expects($this->never())->method('log');

		$this->expectException(NotPermittedException::class);
		$this->service->unassign('observer', 5, 'alice');
	}
}

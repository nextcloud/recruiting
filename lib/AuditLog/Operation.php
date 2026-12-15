<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Recruiting\AuditLog;

/**
 * Operations Recruiting writes to the admin audit log, in the form `app.entity.action`
 *
 * The values are matched by log consumers (filters, alert rules, SIEM imports),
 * so changing one is a breaking change for them. Case names may be renamed.
 */
enum Operation: string {
	case CandidateDeleted = 'recruiting.candidate.deleted';
	case CandidateExported = 'recruiting.candidate.exported';
	case CandidateRejected = 'recruiting.candidate.rejected';
	case DocumentDeleted = 'recruiting.document.deleted';
	case ScreenerAssigned = 'recruiting.screener.assigned';
	case ScreenerUnassigned = 'recruiting.screener.unassigned';
	case OpeningTeamUpdated = 'recruiting.opening_team.updated';
	case SettingsUpdated = 'recruiting.settings.updated';

	/**
	 * Short description of when the operation is logged, used for the documentation
	 */
	public function description(): string {
		return match ($this) {
			self::CandidateDeleted => 'A recruiter deleted a candidate with all their documents, votes, comments, interviews and offers',
			self::CandidateExported => 'A recruiter downloaded the data export (personal data and documents) of a candidate',
			self::CandidateRejected => 'A candidate was rejected, on their own or in a bulk rejection; the reason and the mail text are not logged',
			self::DocumentDeleted => 'A document (such as a CV) was deleted from a candidate',
			self::ScreenerAssigned => 'A user was assigned as screener of a candidate, which gives them access to the candidate',
			self::ScreenerUnassigned => 'A user was removed as screener of a candidate',
			self::OpeningTeamUpdated => 'The hiring team of an opening was set, when the opening was created or edited; the members and their roles are logged, as they decide who can see the opening\'s candidates',
			self::SettingsUpdated => 'An admin changed the Recruiting admin settings; the setting names are logged, not their values',
		};
	}
}

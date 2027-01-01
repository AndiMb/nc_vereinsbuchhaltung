<?php

declare(strict_types=1);

return [
	'routes' => [
		// Page
		['name' => 'page#index', 'url' => '/', 'verb' => 'GET'],

		// Accounts (Kontenrahmen)
		['name' => 'account#index', 'url' => '/api/accounts', 'verb' => 'GET'],
		['name' => 'account#show', 'url' => '/api/accounts/{id}', 'verb' => 'GET'],
		['name' => 'account#create', 'url' => '/api/accounts', 'verb' => 'POST'],
		['name' => 'account#update', 'url' => '/api/accounts/{id}', 'verb' => 'PUT'],
		['name' => 'account#destroy', 'url' => '/api/accounts/{id}', 'verb' => 'DELETE'],
		['name' => 'account#seedDefaults', 'url' => '/api/accounts/seed', 'verb' => 'POST'],
		// Bewusst nicht unter /api/accounts/…: dort finge GET /api/accounts/{id} die Anfrage ab.
		['name' => 'account#chartTemplates', 'url' => '/api/chart-templates', 'verb' => 'GET'],
		['name' => 'account#setOpening', 'url' => '/api/accounts/{id}/opening', 'verb' => 'POST'],
		['name' => 'account#bulkSphere', 'url' => '/api/accounts/sphere-bulk', 'verb' => 'POST'],
		// Kontoabstimmung (#159): POST wegen des Datei-Uploads, liest nur.
		['name' => 'accountReconciliation#run', 'url' => '/api/accounts/{id}/reconciliation', 'verb' => 'POST'],
		['name' => 'journal#byAccount', 'url' => '/api/accounts/{id}/journal', 'verb' => 'GET'],

		// Bank transactions
		['name' => 'transaction#index', 'url' => '/api/transactions', 'verb' => 'GET'],
		['name' => 'transaction#context', 'url' => '/api/transactions/context', 'verb' => 'GET'],
		['name' => 'transaction#assign', 'url' => '/api/transactions/{id}/assign', 'verb' => 'POST'],
		['name' => 'transaction#unassign', 'url' => '/api/transactions/{id}/assign', 'verb' => 'DELETE'],
		['name' => 'transaction#destroy', 'url' => '/api/transactions/{id}', 'verb' => 'DELETE'],
		// KI-Kontovorschläge für offene Bankumsätze (#5)
		['name' => 'aiSuggestion#index', 'url' => '/api/ai-suggestions', 'verb' => 'GET'],
		['name' => 'aiSuggestion#create', 'url' => '/api/ai-suggestions', 'verb' => 'POST'],
		['name' => 'aiSuggestion#settings', 'url' => '/api/ai-suggestions/settings', 'verb' => 'GET'],
		['name' => 'aiSuggestion#saveSettings', 'url' => '/api/ai-suggestions/settings', 'verb' => 'PUT'],
		['name' => 'proposal#index', 'url' => '/api/proposals', 'verb' => 'GET'],
		['name' => 'proposal#dismiss', 'url' => '/api/proposals/{id}/dismiss', 'verb' => 'POST'],

		// Import
		['name' => 'import#preview', 'url' => '/api/import/preview', 'verb' => 'POST'],
		['name' => 'import#commit', 'url' => '/api/import/commit', 'verb' => 'POST'],
		['name' => 'import#xbucPreview', 'url' => '/api/import/xbuc/preview', 'verb' => 'POST'],
		['name' => 'import#xbucCommit', 'url' => '/api/import/xbuc', 'verb' => 'POST'],
		['name' => 'import#xbucCommitWithReset', 'url' => '/api/import/xbuc/reset', 'verb' => 'POST'],
		['name' => 'import#reset', 'url' => '/api/reset', 'verb' => 'POST'],

		// Sicherung und Umzug (Issue #111)
		['name' => 'backup#status', 'url' => '/api/backup/status', 'verb' => 'GET'],
		['name' => 'backup#export', 'url' => '/api/backup/export', 'verb' => 'POST'],
		['name' => 'backup#download', 'url' => '/api/backup/download/{token}', 'verb' => 'GET'],
		['name' => 'backup#inspect', 'url' => '/api/backup/inspect', 'verb' => 'POST'],
		['name' => 'backup#import', 'url' => '/api/backup/import', 'verb' => 'POST'],
		['name' => 'backup#wipe', 'url' => '/api/backup/wipe', 'verb' => 'POST'],

		// Journal / reports
		['name' => 'journal#index', 'url' => '/api/journal', 'verb' => 'GET'],
		['name' => 'journal#balances', 'url' => '/api/journal/balances', 'verb' => 'GET'],
		['name' => 'journal#create', 'url' => '/api/journal', 'verb' => 'POST'],
		['name' => 'journal#update', 'url' => '/api/journal/{id}', 'verb' => 'PUT'],
		['name' => 'journal#reassign', 'url' => '/api/journal/{id}/reassign', 'verb' => 'POST'],
		['name' => 'journal#comment', 'url' => '/api/journal/{id}/comment', 'verb' => 'PUT'],
		['name' => 'journal#destroy', 'url' => '/api/journal/{id}', 'verb' => 'DELETE'],

		// Kollaboration: Änderungsstand für das Polling anderer Browser
		['name' => 'sync#revision', 'url' => '/api/revision', 'verb' => 'GET'],

		// Geschäftsjahre: Liste, Regel, Grenzen, Festschreibung.
		// Die Liste ersetzt die frühere Jahresliste unter /api/journal/years –
		// ein Geschäftsjahr ist seit Issue #8 ein eigener Datensatz und keine
		// aus den Buchungen abgeleitete Zahl mehr.
		['name' => 'period#index', 'url' => '/api/periods', 'verb' => 'GET'],
		['name' => 'period#rule', 'url' => '/api/periods/rule', 'verb' => 'GET'],
		['name' => 'period#saveRule', 'url' => '/api/periods/rule', 'verb' => 'PUT'],
		['name' => 'period#create', 'url' => '/api/periods', 'verb' => 'POST'],
		['name' => 'period#update', 'url' => '/api/periods/{id}', 'verb' => 'PUT', 'requirements' => ['id' => '\d+']],
		['name' => 'period#destroy', 'url' => '/api/periods/{id}', 'verb' => 'DELETE', 'requirements' => ['id' => '\d+']],
		['name' => 'period#closeCheck', 'url' => '/api/periods/{id}/close-check', 'verb' => 'GET'],
		['name' => 'period#close',  'url' => '/api/periods/{id}/close', 'verb' => 'POST'],
		['name' => 'period#reopen', 'url' => '/api/periods/{id}/close', 'verb' => 'DELETE'],

		// Änderungsprotokoll
		['name' => 'audit#index', 'url' => '/api/audit', 'verb' => 'GET'],

		// Berichte / Kostenstellen / Sphären
		['name' => 'report#costCenters', 'url' => '/api/report/costcenters', 'verb' => 'GET'],
		['name' => 'report#rename', 'url' => '/api/report/costcenters', 'verb' => 'PUT'],
		['name' => 'report#spheres', 'url' => '/api/report/spheres', 'verb' => 'GET'],

		// Kostenstellen pflegen (frei definierbar, Modus 'manual')
		['name' => 'costCenter#index', 'url' => '/api/costcenters', 'verb' => 'GET'],
		['name' => 'costCenter#create', 'url' => '/api/costcenters', 'verb' => 'POST'],
		['name' => 'costCenter#assign', 'url' => '/api/costcenters/assign', 'verb' => 'POST'],
		['name' => 'costCenter#update', 'url' => '/api/costcenters/{id}', 'verb' => 'PUT'],
		['name' => 'costCenter#destroy', 'url' => '/api/costcenters/{id}', 'verb' => 'DELETE'],
		// Kostenstellen an der Buchungszeile (Issue #7). Die Routen darüber
		// heißen aus historischen Gründen "costcenters", meinen aber die
		// Auswertungsgruppen.
		['name' => 'bookingCostCenter#index', 'url' => '/api/booking-cost-centers', 'verb' => 'GET'],
		['name' => 'bookingCostCenter#create', 'url' => '/api/booking-cost-centers', 'verb' => 'POST'],
		['name' => 'bookingCostCenter#update', 'url' => '/api/booking-cost-centers/{id}', 'verb' => 'PUT'],
		['name' => 'bookingCostCenter#destroy', 'url' => '/api/booking-cost-centers/{id}', 'verb' => 'DELETE'],
		// Buchungsdimensionen (#354)
		['name' => 'dimension#index', 'url' => '/api/dimensions', 'verb' => 'GET'],
		['name' => 'dimension#create', 'url' => '/api/dimensions', 'verb' => 'POST'],
		['name' => 'dimension#update', 'url' => '/api/dimensions/{id}', 'verb' => 'PUT'],
		['name' => 'dimension#destroy', 'url' => '/api/dimensions/{id}', 'verb' => 'DELETE'],
		['name' => 'costCenterBudget#index', 'url' => '/api/cost-center-budgets', 'verb' => 'GET'],
		['name' => 'costCenterBudget#set', 'url' => '/api/cost-center-budgets', 'verb' => 'PUT'],
		['name' => 'costCenterReport#index', 'url' => '/api/report/cost-center-allocations', 'verb' => 'GET'],
		['name' => 'costCenterReport#print', 'url' => '/api/export/cost-center-allocations', 'verb' => 'GET'],
		['name' => 'costCenterReport#csv', 'url' => '/api/export/cost-center-allocations-csv', 'verb' => 'GET'],
		['name' => 'report#multiyearTrend', 'url' => '/api/report/multiyear-trend', 'verb' => 'GET'],
		['name' => 'report#reserves', 'url' => '/api/report/reserves', 'verb' => 'GET'],

		// Gliederungsbericht: Vorlagen und Auswertung
		['name' => 'reportTemplate#index', 'url' => '/api/report-templates', 'verb' => 'GET'],
		['name' => 'reportTemplate#create', 'url' => '/api/report-templates', 'verb' => 'POST'],
		['name' => 'reportTemplate#addStandard', 'url' => '/api/report-templates/standard', 'verb' => 'POST'],
		['name' => 'reportTemplate#update', 'url' => '/api/report-templates/{id}', 'verb' => 'PUT'],
		['name' => 'reportTemplate#destroy', 'url' => '/api/report-templates/{id}', 'verb' => 'DELETE'],
		['name' => 'reportTemplate#evaluate', 'url' => '/api/report/structured', 'verb' => 'GET'],
		['name' => 'reportTemplate#visual', 'url' => '/api/report/structured/visual', 'verb' => 'GET'],

		// Finanzplan / Budget
		['name' => 'budget#index', 'url' => '/api/budget', 'verb' => 'GET'],
		['name' => 'budget#set', 'url' => '/api/budget', 'verb' => 'POST'],
		['name' => 'budget#unallocated', 'url' => '/api/budget/unallocated', 'verb' => 'GET'],
		['name' => 'budget#snapshots', 'url' => '/api/budget/snapshots', 'verb' => 'GET'],
		['name' => 'budget#createSnapshot', 'url' => '/api/budget/snapshots', 'verb' => 'POST'],
		['name' => 'budget#snapshot', 'url' => '/api/budget/snapshots/{id}', 'verb' => 'GET'],
		['name' => 'budget#deleteSnapshot', 'url' => '/api/budget/snapshots/{id}', 'verb' => 'DELETE'],

		// Berechtigungen
		['name' => 'permission#me', 'url' => '/api/permissions/me', 'verb' => 'GET'],
		['name' => 'permission#index', 'url' => '/api/permissions', 'verb' => 'GET'],
		['name' => 'permission#groups', 'url' => '/api/permissions/groups', 'verb' => 'GET'],
		['name' => 'permission#users', 'url' => '/api/permissions/users', 'verb' => 'GET'],
		['name' => 'permission#setRole', 'url' => '/api/permissions', 'verb' => 'POST'],
		['name' => 'permission#destroy', 'url' => '/api/permissions/{id}', 'verb' => 'DELETE'],

		// Self-Service (Spec §3.4): Zugang ausschließlich über Kontoverknüpfung
		// + self_service_enabled, siehe PermissionMiddleware (vierter
		// instanceof-Sonderfall). Keine Rollenprüfung, kein #[PublicPage].
		['name' => 'self#me', 'url' => '/api/self/me', 'verb' => 'GET'],
		// Issue #76: eigene Kontaktstammdaten pflegen (Spec §3.4 Aktionskatalog).
		['name' => 'self#updateMe', 'url' => '/api/self/me', 'verb' => 'PUT'],
		// Issue #67: Mitglied fordert für sein EIGENES elektronisches Mandat
		// einen (neuen) Einmal-Link an - self_service_enabled +
		// Kontoverknüpfung, wie jeder andere self#-Endpunkt.
		['name' => 'self#requestMandateActivationLink', 'url' => '/api/self/mandate/request-link', 'verb' => 'POST'],
		// Issue #75: Mandats-Aktionskatalog im Self-Service (Spec §3.4) - jede
		// Aktion löst die member_id serverseitig auf und nimmt NIE eine
		// Mandats-ID entgegen (IDOR-Schutz, siehe SelfServiceMandateService).
		['name' => 'self#mandateLegalText', 'url' => '/api/self/mandate/legal-text', 'verb' => 'GET'],
		['name' => 'self#grantMandate', 'url' => '/api/self/mandate', 'verb' => 'POST'],
		['name' => 'self#confirmMandate', 'url' => '/api/self/mandate/confirm', 'verb' => 'POST'],
		['name' => 'self#reconfirmMandate', 'url' => '/api/self/mandate/reconfirm', 'verb' => 'POST'],
		['name' => 'self#changeMandateIban', 'url' => '/api/self/mandate/iban', 'verb' => 'POST'],
		['name' => 'self#replaceMandate', 'url' => '/api/self/mandate/replace', 'verb' => 'POST'],
		['name' => 'self#revokeMandate', 'url' => '/api/self/mandate/revoke', 'verb' => 'POST'],
		// Issue #118: den EIGENEN Entwurf verwerfen (kein Korrigieren, keine Mandats-ID).
		['name' => 'self#discardMandateDraft', 'url' => '/api/self/mandate/discard-draft', 'verb' => 'POST'],

		// Issue #76: Beitrag-Aktionen (Betrag/Turnus, Spec §3.4 Aktionskatalog) -
		// bewusst ohne groupId-Parameter ueberhaupt (Beitragsgruppe wechseln
		// ist "Darf nicht"), siehe SelfController::updateAssignment().
		['name' => 'self#assignments', 'url' => '/api/self/assignments', 'verb' => 'GET'],
		['name' => 'self#previewAssignment', 'url' => '/api/self/assignments/{id}/preview', 'verb' => 'POST'],
		['name' => 'self#updateAssignment', 'url' => '/api/self/assignments/{id}', 'verb' => 'PUT'],
		// Nachweis für den eigenen ermäßigten Beitrag
		['name' => 'self#uploadReductionProof', 'url' => '/api/self/assignments/{id}/reduction-proof', 'verb' => 'POST'],

		// Issue #77: informelle Beitragsbestätigung als druckfertige
		// Live-Ansicht (Spec §3.7) - member_id kommt ausschließlich aus der
		// aufgelösten Kontoverknüpfung, siehe SelfController::certificate().
		['name' => 'self#certificateYears', 'url' => '/api/self/certificate/years', 'verb' => 'GET'],
		['name' => 'self#certificate', 'url' => '/api/self/certificate', 'verb' => 'GET'],
		['name' => 'self#certificatePdf', 'url' => '/api/self/certificate/pdf', 'verb' => 'GET'],
		// Issue #10: eigene Zuwendungsbestätigungen; die ID prüft der Controller gegen die Verknüpfung.
		['name' => 'self#donationReceipts', 'url' => '/api/self/donation-receipts', 'verb' => 'GET'],
		['name' => 'self#donationReceiptPdf', 'url' => '/api/self/donation-receipts/{id}/pdf', 'verb' => 'GET'],

		// Issue #78: eigene "Datenübersicht" (Art. 15 DSGVO) unter "Meine
		// Daten" - member_id ausschließlich aus der Kontoverknüpfung, siehe
		// SelfController::dataOverview().
		['name' => 'self#dataOverview', 'url' => '/api/self/data-overview', 'verb' => 'GET'],

		// Issue #122: eigene Rücklastschriften im Klartext (Spec §3.4
		// Pflicht-UI) - nur lesend, ohne Parameter: member_id ausschließlich
		// aus der Kontoverknüpfung, siehe SelfController::returnedDebits().
		['name' => 'self#returnedDebits', 'url' => '/api/self/returned-debits', 'verb' => 'GET'],

		// Rules
		['name' => 'rule#index', 'url' => '/api/rules', 'verb' => 'GET'],
		['name' => 'rule#create', 'url' => '/api/rules', 'verb' => 'POST'],
		['name' => 'rule#update', 'url' => '/api/rules/{id}', 'verb' => 'PUT'],
		['name' => 'rule#destroy', 'url' => '/api/rules/{id}', 'verb' => 'DELETE'],

		// Zusatzfelder der Mitglieder (#320)
		['name' => 'memberDocument#index', 'url' => '/api/members/{memberId}/documents', 'verb' => 'GET'],
		['name' => 'memberDocument#create', 'url' => '/api/members/{memberId}/documents', 'verb' => 'POST'],
		['name' => 'memberDocument#view', 'url' => '/api/member-documents/{id}/view', 'verb' => 'GET'],
		['name' => 'memberDocument#destroy', 'url' => '/api/member-documents/{id}', 'verb' => 'DELETE'],
		['name' => 'memberField#index', 'url' => '/api/member-fields', 'verb' => 'GET'],
		['name' => 'memberField#create', 'url' => '/api/member-fields', 'verb' => 'POST'],
		['name' => 'memberField#reorder', 'url' => '/api/member-fields/order', 'verb' => 'POST'],
		['name' => 'memberField#update', 'url' => '/api/member-fields/{id}', 'verb' => 'PUT'],
		['name' => 'memberField#destroy', 'url' => '/api/member-fields/{id}', 'verb' => 'DELETE'],

		// Mitglieder-Stammdaten (Spec §2.2, docs/specs/beitraege-sepa-modul-spec.md)
		['name' => 'member#index', 'url' => '/api/members', 'verb' => 'GET'],
		['name' => 'member#show', 'url' => '/api/members/{id}', 'verb' => 'GET'],
		['name' => 'member#create', 'url' => '/api/members', 'verb' => 'POST'],
		['name' => 'member#update', 'url' => '/api/members/{id}', 'verb' => 'PUT'],
		['name' => 'member#destroy', 'url' => '/api/members/{id}', 'verb' => 'DELETE'],
		['name' => 'member#leave', 'url' => '/api/members/{id}/leave', 'verb' => 'POST'],
		['name' => 'member#reactivate', 'url' => '/api/members/{id}/reactivate', 'verb' => 'POST'],
		['name' => 'member#linkSuggestions', 'url' => '/api/members/{id}/link-suggestions', 'verb' => 'GET'],
		// Vorschläge aller Mitglieder auf einmal (Spalte „Nextcloud-Konto?“ der Liste)
		['name' => 'member#allLinkSuggestions', 'url' => '/api/member-link-suggestions', 'verb' => 'GET'],
		['name' => 'member#link', 'url' => '/api/members/{id}/link', 'verb' => 'POST'],
		['name' => 'member#unlink', 'url' => '/api/members/{id}/unlink', 'verb' => 'POST'],
		['name' => 'member#resendLinkConfirmation', 'url' => '/api/members/{id}/link/resend', 'verb' => 'POST'],
		// Bittet das Mitglied per Mail, sein SEPA-Mandat in „Mein Bereich" selbst einzurichten.
		['name' => 'member#requestMandate', 'url' => '/api/members/{id}/mandate-request', 'verb' => 'POST'],
		// Willkommens-Mail an die Mailadresse der Akte, unabhängig vom Nextcloud-Konto: Vorlage in den
		// Einstellungen, beim Aufnehmen für den einzelnen Fall überschreibbar.
		['name' => 'preNotification#settings', 'url' => '/api/prenotification/template', 'verb' => 'GET'],
		['name' => 'preNotification#save', 'url' => '/api/prenotification/template', 'verb' => 'PUT'],
		// Rechnungseingang per E-Mail (#402)
		['name' => 'mailInbox#settings', 'url' => '/api/mail-inbox', 'verb' => 'GET'],
		['name' => 'mailInbox#save', 'url' => '/api/mail-inbox', 'verb' => 'PUT'],
		['name' => 'mailInbox#fetch', 'url' => '/api/mail-inbox/fetch', 'verb' => 'POST'],
		['name' => 'welcomeMail#template', 'url' => '/api/welcome-mail/template', 'verb' => 'GET'],
		['name' => 'welcomeMail#saveTemplate', 'url' => '/api/welcome-mail/template', 'verb' => 'PUT'],
		['name' => 'welcomeMail#send', 'url' => '/api/members/{id}/welcome-mail', 'verb' => 'POST'],
		// Auswahlen und Rechte für „Nextcloud-Konto anlegen“ (das Konto legt das Frontend über OCS an).
		['name' => 'nextcloudAccount#options', 'url' => '/api/nextcloud-account/options', 'verb' => 'GET'],
		// DSGVO-Anonymisierung (Spec §3.8, Issue #78) - Reife-Anzeige +
		// manuelle, irreversible Bestätigung je Mitglied durch den Buchhalter.
		['name' => 'member#anonymizationStatus', 'url' => '/api/members/{id}/anonymization', 'verb' => 'GET'],
		['name' => 'member#anonymize', 'url' => '/api/members/{id}/anonymize', 'verb' => 'POST'],

		// Aufgaben/Störfälle (Spec §7, Grundlage siehe lib/Db/Task.php)
		['name' => 'task#index', 'url' => '/api/tasks', 'verb' => 'GET'],

		// Massenanlage von Mitgliedern aus einer CSV-Liste
		['name' => 'memberImport#preview', 'url' => '/api/sepa/members/import/preview', 'verb' => 'POST'],
		['name' => 'memberImport#import', 'url' => '/api/sepa/members/import', 'verb' => 'POST'],

		// Mandats-Lifecycle (Issue #66, Papier-Weg), siehe MandateService.
		['name' => 'mandate#index', 'url' => '/api/mandates', 'verb' => 'GET'],
		['name' => 'mandate#create', 'url' => '/api/mandates', 'verb' => 'POST'],
		['name' => 'mandate#byMember', 'url' => '/api/mandates/by-member/{memberId}', 'verb' => 'GET'],
		['name' => 'mandate#show', 'url' => '/api/mandates/{id}', 'verb' => 'GET'],
		['name' => 'mandate#activate', 'url' => '/api/mandates/{id}/activate', 'verb' => 'POST'],
		['name' => 'mandate#suspend', 'url' => '/api/mandates/{id}/suspend', 'verb' => 'POST'],
		['name' => 'mandate#resume', 'url' => '/api/mandates/{id}/resume', 'verb' => 'POST'],
		['name' => 'mandate#revoke', 'url' => '/api/mandates/{id}/revoke', 'verb' => 'POST'],
		['name' => 'mandate#correctAccountHolderName', 'url' => '/api/mandates/{id}/correct-name', 'verb' => 'POST'],
		['name' => 'mandate#amendBankDetails', 'url' => '/api/mandates/{id}/amend-bank-details', 'verb' => 'POST'],
		['name' => 'mandate#replace', 'url' => '/api/mandates/{id}/replace', 'verb' => 'POST'],
		// Issue #118: Entwurf korrigieren (ohne Amendment) bzw. verwerfen.
		['name' => 'mandate#correctDraft', 'url' => '/api/mandates/{id}/correct-draft', 'verb' => 'POST'],
		['name' => 'mandate#discardDraft', 'url' => '/api/mandates/{id}/discard-draft', 'verb' => 'POST'],
		['name' => 'mandate#reopenAmendment', 'url' => '/api/mandates/amendments/{amendmentId}/reopen', 'verb' => 'POST'],
		['name' => 'mandate#uploadDocument', 'url' => '/api/mandates/{id}/document', 'verb' => 'POST'],
		['name' => 'mandate#downloadDocument', 'url' => '/api/mandates/{id}/document', 'verb' => 'GET'],

		// Elektronische Mandatserteilung (Issue #67)
		['name' => 'mandate#createElectronic', 'url' => '/api/mandates/electronic', 'verb' => 'POST'],
		['name' => 'mandate#sendActivationLink', 'url' => '/api/mandates/{id}/send-activation-link', 'verb' => 'POST'],
		['name' => 'mandate#sendReconfirmationLink', 'url' => '/api/mandates/{id}/send-reconfirmation-link', 'verb' => 'POST'],
		['name' => 'mandate#form', 'url' => '/api/mandates/{id}/form', 'verb' => 'GET'],
		['name' => 'mandateLegalText#current', 'url' => '/api/mandate-legal-text', 'verb' => 'GET'],
		['name' => 'mandateLegalText#history', 'url' => '/api/mandate-legal-text/history', 'verb' => 'GET'],
		['name' => 'mandateLegalText#update', 'url' => '/api/mandate-legal-text', 'verb' => 'POST'],
		// Erneute Bestätigung nach einer neuen Fassung: Stand und Versand der Links (verwalter).
		['name' => 'mandateLegalText#reconfirmation', 'url' => '/api/mandate-legal-text/reconfirmation', 'verb' => 'GET'],
		['name' => 'mandateLegalText#sendReconfirmation', 'url' => '/api/mandate-legal-text/reconfirmation/send', 'verb' => 'POST'],

		// Öffentliche, login-lose Zustimmungsseite des Einmal-Links (Issue #67,
		// Spec §2.2) - AUSSERHALB von /api/, funktioniert auch für Mitglieder
		// ohne NC-Konto. Kein Rollen-Bypass über die Middleware nötig: die
		// Middleware überspringt diesen Controller komplett (siehe
		// PermissionMiddleware), die Absicherung übernimmt allein der Token.
		['name' => 'mandateConsent#show', 'url' => '/mandate-consent/{token}', 'verb' => 'GET'],
		['name' => 'mandateConsent#accept', 'url' => '/mandate-consent/{token}', 'verb' => 'POST'],
		// Bestätigung der Kontoverknüpfung durch das Mitglied (#295): angemeldet, aber ohne Rolle;
		// die Middleware überspringt den Controller, die Absicherung sind Token und angemeldetes Konto.
		['name' => 'memberLink#show', 'url' => '/link-account/{token}', 'verb' => 'GET'],
		['name' => 'memberLink#confirm', 'url' => '/link-account/{token}', 'verb' => 'POST'],

		// Offene Posten
		['name' => 'openItem#index', 'url' => '/api/open-items', 'verb' => 'GET'],
		['name' => 'openItem#counts', 'url' => '/api/open-items/counts', 'verb' => 'GET'],
		['name' => 'openItem#create', 'url' => '/api/open-items', 'verb' => 'POST'],
		['name' => 'openItem#markPaid', 'url' => '/api/open-items/{id}/pay', 'verb' => 'POST'],
		['name' => 'openItem#cancel', 'url' => '/api/open-items/{id}/cancel', 'verb' => 'POST'],
		['name' => 'openItem#reopen', 'url' => '/api/open-items/{id}/reopen', 'verb' => 'POST'],
		['name' => 'openItem#destroy', 'url' => '/api/open-items/{id}', 'verb' => 'DELETE'],

		// Auslagenerstattung (docs/specs/reimbursement-design.md). Mitglieder: ohne vbh-Rolle, Zugang über
		// Kontoverknüpfung und Schalter (PermissionMiddleware::authorizeSelfReimbursement); die
		// member_id kommt nie aus dem Request. Verwaltung: Rechte je Methode per #[RequiresRole].
		['name' => 'selfReimbursement#index', 'url' => '/api/self/reimbursements', 'verb' => 'GET'],
		['name' => 'selfReimbursement#create', 'url' => '/api/self/reimbursements', 'verb' => 'POST'],
		['name' => 'selfReimbursement#show', 'url' => '/api/self/reimbursements/{id}', 'verb' => 'GET'],
		['name' => 'selfReimbursement#withdraw', 'url' => '/api/self/reimbursements/{id}/withdraw', 'verb' => 'POST'],
		['name' => 'selfReimbursement#addReceipt', 'url' => '/api/self/reimbursements/{id}/receipts', 'verb' => 'POST'],
		['name' => 'selfReimbursement#removeReceipt', 'url' => '/api/self/reimbursements/{id}/receipts/{fileId}', 'verb' => 'DELETE'],
		['name' => 'selfReimbursement#receipt', 'url' => '/api/self/reimbursements/{id}/receipts/{fileId}/view', 'verb' => 'GET'],
		// Entwürfe (Issue #356): nur das eigene Mitglied, Verwalter sehen sie nie.
		['name' => 'selfReimbursement#createDraft', 'url' => '/api/self/reimbursement-drafts', 'verb' => 'POST'],
		['name' => 'selfReimbursement#updateDraft', 'url' => '/api/self/reimbursement-drafts/{id}', 'verb' => 'POST'],
		['name' => 'selfReimbursement#deleteDraft', 'url' => '/api/self/reimbursement-drafts/{id}', 'verb' => 'DELETE'],
		['name' => 'selfReimbursement#submitDraft', 'url' => '/api/self/reimbursement-drafts/{id}/submit', 'verb' => 'POST'],
		['name' => 'selfReimbursement#draftFile', 'url' => '/api/self/reimbursement-drafts/{id}/files/{fileId}/view', 'verb' => 'GET'],
		// Rechnungen zur Zahlung durch den Verein (#498): freigeschaltete Konten ohne Rolle,
		// Zugang über PermissionMiddleware::authorizeInvoiceSubmission().
		['name' => 'invoiceSubmission#index', 'url' => '/api/invoice-submissions', 'verb' => 'GET'],
		['name' => 'invoiceSubmission#create', 'url' => '/api/invoice-submissions', 'verb' => 'POST'],
		['name' => 'invoiceSubmission#show', 'url' => '/api/invoice-submissions/{id}', 'verb' => 'GET'],
		['name' => 'invoiceSubmission#withdraw', 'url' => '/api/invoice-submissions/{id}/withdraw', 'verb' => 'POST'],
		['name' => 'invoiceSubmission#addReceipt', 'url' => '/api/invoice-submissions/{id}/receipts', 'verb' => 'POST'],
		['name' => 'invoiceSubmission#receipt', 'url' => '/api/invoice-submissions/{id}/receipts/{fileId}/view', 'verb' => 'GET'],
		['name' => 'reimbursement#index', 'url' => '/api/reimbursements', 'verb' => 'GET'],
		['name' => 'reimbursement#submissionSettings', 'url' => '/api/reimbursements/submission-settings', 'verb' => 'GET'],
		['name' => 'reimbursement#saveSubmissionSettings', 'url' => '/api/reimbursements/submission-settings', 'verb' => 'PUT'],
		['name' => 'reimbursement#summary', 'url' => '/api/reimbursements/summary', 'verb' => 'GET'],
		['name' => 'reimbursement#suggestions', 'url' => '/api/reimbursements/suggestions', 'verb' => 'GET'],
		['name' => 'reimbursement#numberRange', 'url' => '/api/reimbursements/number-range', 'verb' => 'GET'],
		['name' => 'reimbursement#updateNumberRange', 'url' => '/api/reimbursements/number-range', 'verb' => 'PUT'],
		['name' => 'reimbursement#show', 'url' => '/api/reimbursements/{id}', 'verb' => 'GET'],
		['name' => 'reimbursement#approve', 'url' => '/api/reimbursements/{id}/approve', 'verb' => 'POST'],
		['name' => 'reimbursement#reject', 'url' => '/api/reimbursements/{id}/reject', 'verb' => 'POST'],
		['name' => 'reimbursement#updateDetails', 'url' => '/api/reimbursements/{id}/details', 'verb' => 'POST'],
		['name' => 'reimbursement#correct', 'url' => '/api/reimbursements/{id}/correct', 'verb' => 'POST'],
		['name' => 'reimbursement#transfer', 'url' => '/api/reimbursements/{id}/transfer', 'verb' => 'GET'],
		['name' => 'reimbursement#transferred', 'url' => '/api/reimbursements/{id}/transferred', 'verb' => 'POST'],
		['name' => 'reimbursement#notTransferred', 'url' => '/api/reimbursements/{id}/transferred', 'verb' => 'DELETE'],
		['name' => 'reimbursement#revertPayment', 'url' => '/api/reimbursements/{id}/revert-payment', 'verb' => 'POST'],
		['name' => 'reimbursement#assignTransaction', 'url' => '/api/reimbursements/{id}/assign', 'verb' => 'POST'],
		['name' => 'reimbursement#pay', 'url' => '/api/reimbursements/{id}/pay', 'verb' => 'POST'],
		['name' => 'reimbursement#receipt', 'url' => '/api/reimbursements/{id}/receipts/{fileId}/view', 'verb' => 'GET'],

		// Rechnungsmodul (Epic #168): Empfänger
		['name' => 'debtor#index', 'url' => '/api/debtors', 'verb' => 'GET'],
		['name' => 'debtor#create', 'url' => '/api/debtors', 'verb' => 'POST'],
		['name' => 'debtor#show', 'url' => '/api/debtors/{id}', 'verb' => 'GET'],
		['name' => 'debtor#update', 'url' => '/api/debtors/{id}', 'verb' => 'PUT'],
		['name' => 'debtor#destroy', 'url' => '/api/debtors/{id}', 'verb' => 'DELETE'],
		['name' => 'debtor#fromMember', 'url' => '/api/debtors/from-member/{memberId}', 'verb' => 'POST'],

		// Rechnungsmodul (Epic #168): Rechnungen und Nummernkreise
		['name' => 'invoiceTemplate#index', 'url' => '/api/invoice-templates', 'verb' => 'GET'],
		['name' => 'invoiceTemplate#create', 'url' => '/api/invoice-templates', 'verb' => 'POST'],
		['name' => 'invoiceTemplate#update', 'url' => '/api/invoice-templates/{id}', 'verb' => 'PUT'],
		['name' => 'invoiceTemplate#destroy', 'url' => '/api/invoice-templates/{id}', 'verb' => 'DELETE'],
		['name' => 'invoicePlan#index', 'url' => '/api/invoice-plans', 'verb' => 'GET'],
		['name' => 'invoicePlan#create', 'url' => '/api/invoice-plans', 'verb' => 'POST'],
		['name' => 'invoicePlan#runDue', 'url' => '/api/invoice-plans/run-due', 'verb' => 'POST'],
		['name' => 'invoicePlan#update', 'url' => '/api/invoice-plans/{id}', 'verb' => 'PUT'],
		['name' => 'invoicePlan#setActive', 'url' => '/api/invoice-plans/{id}/active', 'verb' => 'POST'],
		['name' => 'invoicePlan#destroy', 'url' => '/api/invoice-plans/{id}', 'verb' => 'DELETE'],
		// Sammelrechnungen aus einer Tabelle (#243)
		['name' => 'invoiceBatch#index', 'url' => '/api/invoice-batches', 'verb' => 'GET'],
		['name' => 'invoiceBatch#preview', 'url' => '/api/invoice-batches/preview', 'verb' => 'POST'],
		['name' => 'invoiceBatch#create', 'url' => '/api/invoice-batches', 'verb' => 'POST'],
		['name' => 'invoiceBatch#update', 'url' => '/api/invoice-batches/{id}', 'verb' => 'PUT'],
		['name' => 'invoiceBatch#destroy', 'url' => '/api/invoice-batches/{id}', 'verb' => 'DELETE'],
		['name' => 'invoice#index', 'url' => '/api/invoices', 'verb' => 'GET'],
		['name' => 'invoice#meta', 'url' => '/api/invoices/meta', 'verb' => 'GET'],
		['name' => 'invoice#suggestions', 'url' => '/api/invoices/suggestions', 'verb' => 'GET'],
		['name' => 'invoice#numberRanges', 'url' => '/api/invoice-number-ranges', 'verb' => 'GET'],
		['name' => 'invoice#updateNumberRange', 'url' => '/api/invoice-number-ranges/{kind}', 'verb' => 'PUT'],
		['name' => 'invoice#create', 'url' => '/api/invoices', 'verb' => 'POST'],
		['name' => 'invoice#show', 'url' => '/api/invoices/{id}', 'verb' => 'GET'],
		['name' => 'invoice#update', 'url' => '/api/invoices/{id}', 'verb' => 'PUT'],
		['name' => 'invoice#destroy', 'url' => '/api/invoices/{id}', 'verb' => 'DELETE'],
		['name' => 'invoice#duplicate', 'url' => '/api/invoices/{id}/duplicate', 'verb' => 'POST'],
		['name' => 'invoice#issue', 'url' => '/api/invoices/{id}/issue', 'verb' => 'POST'],
		['name' => 'invoice#pdf', 'url' => '/api/invoices/{id}/pdf', 'verb' => 'GET'],
		['name' => 'invoice#eInvoice', 'url' => '/api/invoices/{id}/e-invoice', 'verb' => 'POST'],
		['name' => 'invoice#document', 'url' => '/api/invoices/{id}/documents/{documentId}', 'verb' => 'GET'],
		['name' => 'invoice#mailDefaults', 'url' => '/api/invoices/{id}/mail-defaults', 'verb' => 'GET'],
		['name' => 'invoice#send', 'url' => '/api/invoices/{id}/send', 'verb' => 'POST'],
		['name' => 'invoice#sendTest', 'url' => '/api/invoices/{id}/send-test', 'verb' => 'POST'],
		['name' => 'invoice#dunningDefaults', 'url' => '/api/invoices/{id}/dunning-defaults', 'verb' => 'GET'],
		['name' => 'invoice#dun', 'url' => '/api/invoices/{id}/dunning', 'verb' => 'POST'],
		['name' => 'invoice#dunTest', 'url' => '/api/invoices/{id}/dunning-test', 'verb' => 'POST'],
		['name' => 'invoice#cancel', 'url' => '/api/invoices/{id}/cancel', 'verb' => 'POST'],
		['name' => 'invoice#pay', 'url' => '/api/invoices/{id}/payments', 'verb' => 'POST'],
		['name' => 'invoice#payManually', 'url' => '/api/invoices/{id}/payments/manual', 'verb' => 'POST'],
		['name' => 'invoice#payFromInvoice', 'url' => '/api/invoices/{id}/payments/transfer', 'verb' => 'POST'],
		['name' => 'invoice#revertPayment', 'url' => '/api/invoices/{id}/payments/{paymentId}', 'verb' => 'DELETE'],

		// Beitragsgruppen & Zuweisungen (Issue #68)
		['name' => 'contributionGroup#index', 'url' => '/api/contribution-groups', 'verb' => 'GET'],
		['name' => 'contributionGroup#create', 'url' => '/api/contribution-groups', 'verb' => 'POST'],
		['name' => 'contributionGroup#update', 'url' => '/api/contribution-groups/{id}', 'verb' => 'PUT'],
		['name' => 'contributionGroup#destroy', 'url' => '/api/contribution-groups/{id}', 'verb' => 'DELETE'],
		['name' => 'contributionGroup#minAmountPreview', 'url' => '/api/contribution-groups/{id}/min-amount-preview', 'verb' => 'GET'],
		['name' => 'contributionGroup#applyMinAmountIncrease', 'url' => '/api/contribution-groups/{id}/min-amount-increase', 'verb' => 'POST'],

		['name' => 'assignment#index', 'url' => '/api/assignments', 'verb' => 'GET'],
		['name' => 'assignment#create', 'url' => '/api/assignments', 'verb' => 'POST'],
		['name' => 'assignment#previewNew', 'url' => '/api/assignments/preview', 'verb' => 'POST'],
		['name' => 'assignment#previewChange', 'url' => '/api/assignments/{id}/preview-change', 'verb' => 'POST'],
		['name' => 'assignment#update', 'url' => '/api/assignments/{id}', 'verb' => 'PUT'],
		['name' => 'assignment#setMinAmountOverride', 'url' => '/api/assignments/{id}/min-amount-override', 'verb' => 'POST'],
		['name' => 'assignment#end', 'url' => '/api/assignments/{id}/end', 'verb' => 'POST'],
		// Beitragspausen
		['name' => 'memberPause#index', 'url' => '/api/member-pauses', 'verb' => 'GET'],
		['name' => 'memberPause#create', 'url' => '/api/member-pauses', 'verb' => 'POST'],
		['name' => 'memberPause#update', 'url' => '/api/member-pauses/{id}', 'verb' => 'PUT'],
		['name' => 'memberPause#destroy', 'url' => '/api/member-pauses/{id}', 'verb' => 'DELETE'],
		// Ermäßigte Beiträge und ihre Nachweise
		['name' => 'reduction#index', 'url' => '/api/reductions', 'verb' => 'GET'],
		['name' => 'reduction#upload', 'url' => '/api/reductions/{assignmentId}/proof', 'verb' => 'POST'],
		['name' => 'reduction#document', 'url' => '/api/reduction-proofs/{id}/view', 'verb' => 'GET'],
		['name' => 'reduction#approve', 'url' => '/api/reduction-proofs/{id}/approve', 'verb' => 'POST'],
		['name' => 'reduction#reject', 'url' => '/api/reduction-proofs/{id}/reject', 'verb' => 'POST'],
		['name' => 'assignment#events', 'url' => '/api/assignments/{id}/events', 'verb' => 'GET'],

		// Forderungen inkl. manueller Einzelforderung (Issue #68)
		['name' => 'claim#index', 'url' => '/api/claims', 'verb' => 'GET'],
		['name' => 'claim#overview', 'url' => '/api/claims/overview', 'verb' => 'GET'],
		['name' => 'claim#create', 'url' => '/api/claims', 'verb' => 'POST'],
		['name' => 'claim#settle', 'url' => '/api/claims/{id}/settle', 'verb' => 'POST'],
		['name' => 'claim#markPrenotified', 'url' => '/api/claims/{id}/prenotified', 'verb' => 'POST'],
		['name' => 'claim#cancel', 'url' => '/api/claims/{id}/cancel', 'verb' => 'POST'],
		['name' => 'claim#defer', 'url' => '/api/claims/{id}/defer', 'verb' => 'POST'],
		['name' => 'claim#undefer', 'url' => '/api/claims/{id}/undefer', 'verb' => 'POST'],

		// Terminplan & Einzugszyklus-Einstellungen (Issue #70)
		['name' => 'dueDateSchedule#index', 'url' => '/api/due-date-schedule', 'verb' => 'GET'],
		['name' => 'dueDateSchedule#setDefaultDay', 'url' => '/api/due-date-schedule/{intervalMonths}/default-day', 'verb' => 'POST'],
		['name' => 'dueDateSchedule#setOverride', 'url' => '/api/due-date-schedule/{intervalMonths}/overrides/{periodIndex}', 'verb' => 'POST'],
		['name' => 'dueDateSchedule#preview', 'url' => '/api/due-date-schedule/{intervalMonths}/preview', 'verb' => 'POST'],
		['name' => 'dueDateSchedule#setSchedule', 'url' => '/api/due-date-schedule/{intervalMonths}', 'verb' => 'PUT'],
		['name' => 'dueDateSchedule#setLeadDays', 'url' => '/api/due-date-schedule/lead-days', 'verb' => 'POST'],

		// Lastschriftlauf: Freigabe & Einreichung (Issue #71)
		['name' => 'debitBatch#preview', 'url' => '/api/debit-batches/preview', 'verb' => 'GET'],
		['name' => 'debitBatch#timeline', 'url' => '/api/debit-batches/timeline', 'verb' => 'GET'],
		['name' => 'debitBatch#settings', 'url' => '/api/debit-batches/settings', 'verb' => 'GET'],
		['name' => 'debitBatch#updateSettings', 'url' => '/api/debit-batches/settings', 'verb' => 'POST'],
		['name' => 'debitBatch#index', 'url' => '/api/debit-batches', 'verb' => 'GET'],
		['name' => 'debitBatch#release', 'url' => '/api/debit-batches', 'verb' => 'POST'],
		['name' => 'debitBatch#show', 'url' => '/api/debit-batches/{id}', 'verb' => 'GET'],
		['name' => 'debitBatch#submit', 'url' => '/api/debit-batches/{id}/submit', 'verb' => 'POST'],
		['name' => 'debitBatch#discard', 'url' => '/api/debit-batches/{id}/discard', 'verb' => 'POST'],
		['name' => 'debitBatch#reschedule', 'url' => '/api/debit-batches/{id}/reschedule', 'verb' => 'POST'],
		['name' => 'debitBatch#xml', 'url' => '/api/debit-batches/{id}/xml', 'verb' => 'GET'],

		// Bankimport-Härtung & Einzugs-/Rücklastschrift-Verbuchung (Issue #72)
		['name' => 'sepaImport#pending', 'url' => '/api/sepa-import/pending', 'verb' => 'GET'],
		['name' => 'sepaImport#settings', 'url' => '/api/sepa-import/settings', 'verb' => 'GET'],
		['name' => 'sepaImport#updateSettings', 'url' => '/api/sepa-import/settings', 'verb' => 'POST'],
		['name' => 'sepaImport#show', 'url' => '/api/sepa-import/{bankTxId}', 'verb' => 'GET'],
		['name' => 'sepaImport#settle', 'url' => '/api/sepa-import/{bankTxId}/settle', 'verb' => 'POST'],
		['name' => 'sepaImport#incomingPaymentSuggestions', 'url' => '/api/sepa-import/{bankTxId}/incoming-payment-suggestions', 'verb' => 'GET'],
		['name' => 'sepaImport#confirmIncomingPayment', 'url' => '/api/sepa-import/{bankTxId}/incoming-payment-suggestions/{openItemId}', 'verb' => 'POST'],
		['name' => 'sepaImport#assign', 'url' => '/api/sepa-import/details/{id}/assign', 'verb' => 'POST'],
		['name' => 'sepaImport#reject', 'url' => '/api/sepa-import/details/{id}/reject', 'verb' => 'POST'],
		['name' => 'sepaImport#markUnmatched', 'url' => '/api/sepa-import/details/{id}/unmatched', 'verb' => 'POST'],

		// Bankabgleich im Einzug-Unterreiter (Issue #105): Arbeitsliste, Vorschau der Buchung, Zahlungseingang ablehnen
		['name' => 'bankReconciliation#index', 'url' => '/api/bank-reconciliation', 'verb' => 'GET'],
		['name' => 'bankReconciliation#preview', 'url' => '/api/bank-reconciliation/{bankTxId}/preview', 'verb' => 'GET'],
		['name' => 'bankReconciliation#rejectIncomingPayment', 'url' => '/api/bank-reconciliation/{bankTxId}/incoming-payment-suggestions/{openItemId}/reject', 'verb' => 'POST'],

		// Export (CSV-Download)
		['name' => 'export#journal',  'url' => '/api/export/journal',  'verb' => 'GET'],
		['name' => 'export#journalSelection', 'url' => '/api/export/journal', 'verb' => 'POST'],
		['name' => 'export#balances', 'url' => '/api/export/balances', 'verb' => 'GET'],
		['name' => 'export#accountStatement', 'url' => '/api/export/account/{id}', 'verb' => 'GET'],
		['name' => 'export#accountStatementPrint', 'url' => '/api/export/account/{id}/print', 'verb' => 'GET'],
		['name' => 'export#report',   'url' => '/api/export/report',   'verb' => 'GET'],
		['name' => 'export#budget',   'url' => '/api/export/budget',   'verb' => 'GET'],
		['name' => 'export#budgetUnallocated', 'url' => '/api/export/budget-unallocated', 'verb' => 'GET'],
		['name' => 'export#finanzplan', 'url' => '/api/export/finanzplan', 'verb' => 'GET'],
		['name' => 'export#gliederungsbericht', 'url' => '/api/export/gliederungsbericht', 'verb' => 'GET'],
		['name' => 'export#gliederungsberichtCsv', 'url' => '/api/export/gliederungsbericht-csv', 'verb' => 'GET'],
		['name' => 'export#gliederungsberichtVisuell', 'url' => '/api/export/gliederungsbericht-visuell', 'verb' => 'GET'],
		['name' => 'export#multiyear', 'url' => '/api/export/multiyear', 'verb' => 'GET'],
		['name' => 'export#kassenbericht', 'url' => '/api/export/kassenbericht', 'verb' => 'GET'],
		['name' => 'export#gliederungsberichtPdf', 'url' => '/api/export/gliederungsbericht/pdf', 'verb' => 'GET'],
		['name' => 'export#gliederungsberichtVisuellPdf', 'url' => '/api/export/gliederungsbericht-visuell/pdf', 'verb' => 'GET'],
		['name' => 'export#kassenberichtPdf', 'url' => '/api/export/kassenbericht/pdf', 'verb' => 'GET'],
		['name' => 'export#kurzbericht', 'url' => '/api/export/kurzbericht', 'verb' => 'GET'],
		['name' => 'export#attachments', 'url' => '/api/export/attachments', 'verb' => 'GET'],

		// Issue #77: Beitragsbestätigung eines Mitglieds, Stellvertretung
		// durch den Kassenwart über die Admin-Akte (Spec §3.7).
		['name' => 'export#beitragsbescheinigungYears', 'url' => '/api/export/beitragsbescheinigung/{memberId}/years', 'verb' => 'GET'],
		['name' => 'export#beitragsbescheinigung', 'url' => '/api/export/beitragsbescheinigung/{memberId}', 'verb' => 'GET'],
		['name' => 'export#beitragsbescheinigungPdf', 'url' => '/api/export/beitragsbescheinigung/{memberId}/pdf', 'verb' => 'GET'],

		// Issue #10: Zuwendungsbestätigungen über Mitgliedsbeiträge.
		['name' => 'donationReceipt#settings', 'url' => '/api/donation-receipts/settings', 'verb' => 'GET'],
		['name' => 'donationReceipt#updateSettings', 'url' => '/api/donation-receipts/settings', 'verb' => 'PUT'],
		['name' => 'donationReceipt#member', 'url' => '/api/donation-receipts/member/{memberId}', 'verb' => 'GET'],
		['name' => 'donationReceipt#issue', 'url' => '/api/donation-receipts', 'verb' => 'POST'],
		['name' => 'donationReceipt#issueSingle', 'url' => '/api/donation-receipts/single', 'verb' => 'POST'],
		['name' => 'donationPlan#index', 'url' => '/api/donation-plans', 'verb' => 'GET'],
		['name' => 'donationPlan#create', 'url' => '/api/donation-plans', 'verb' => 'POST'],
		['name' => 'donationPlan#preview', 'url' => '/api/donation-plans/preview', 'verb' => 'POST'],
		['name' => 'donationPlan#update', 'url' => '/api/donation-plans/{id}', 'verb' => 'PUT'],
		['name' => 'donationPlan#end', 'url' => '/api/donation-plans/{id}/end', 'verb' => 'POST'],
		['name' => 'donationReceipt#donations', 'url' => '/api/donations', 'verb' => 'GET'],
		['name' => 'donationReceipt#assignDonation', 'url' => '/api/donations/{journalId}', 'verb' => 'PUT'],
		['name' => 'donationReceipt#unassignDonation', 'url' => '/api/donations/{journalId}', 'verb' => 'DELETE'],
		['name' => 'donationReceipt#void', 'url' => '/api/donation-receipts/{id}/void', 'verb' => 'POST'],
		['name' => 'donationReceipt#pdf', 'url' => '/api/donation-receipts/{id}/pdf', 'verb' => 'GET'],

		// Issue #78: "Datenübersicht" eines Mitglieds (Art. 15 DSGVO),
		// Stellvertretung durch den Kassenwart über die Admin-Akte (Spec §3.8).
		['name' => 'export#datenuebersicht', 'url' => '/api/export/datenuebersicht/{memberId}', 'verb' => 'GET'],

		// Einstellungen
		['name' => 'settings#index',  'url' => '/api/settings', 'verb' => 'GET'],
		['name' => 'settings#update', 'url' => '/api/settings', 'verb' => 'POST'],
		['name' => 'settings#folders', 'url' => '/api/settings/folders', 'verb' => 'GET'],

		// Corporate Design (Vereins-Logo für den Kurzbericht)
		['name' => 'branding#view', 'url' => '/api/settings/logo', 'verb' => 'GET'],
		['name' => 'branding#upload', 'url' => '/api/settings/logo', 'verb' => 'POST'],
		['name' => 'branding#destroy', 'url' => '/api/settings/logo', 'verb' => 'DELETE'],

		// Hilfe (Handbuch als lesbare Seite, druckfertige Kassenprüfer-Kurzanleitung)
		['name' => 'help#handbuch', 'url' => '/api/help/handbuch', 'verb' => 'GET'],
		['name' => 'help#pruefleitfaden', 'url' => '/api/help/pruefleitfaden', 'verb' => 'GET'],

		// Was ist neu (Splash-Screen nach Updates)
		['name' => 'whatsNew#index', 'url' => '/api/whatsnew', 'verb' => 'GET'],
		['name' => 'whatsNew#markSeen', 'url' => '/api/whatsnew/seen', 'verb' => 'POST'],

		// Beispieldaten (Onboarding: risikolos ausprobieren)
		['name' => 'demo#seed', 'url' => '/api/demo/seed', 'verb' => 'POST'],

		// Belegablage
		['name' => 'attachment#counts',   'url' => '/api/attachments/counts',              'verb' => 'GET'],
		['name' => 'attachment#suggest',      'url' => '/api/attachments/suggest',       'verb' => 'POST'],
		['name' => 'attachment#suggestions',  'url' => '/api/attachments/suggestions',   'verb' => 'GET'],
		['name' => 'attachment#linkSuggested', 'url' => '/api/attachments/link-suggested', 'verb' => 'POST'],
		// Wächter-Ordner: Dateien ohne Buchung, Belege ohne Datei, Verknüpfen
		['name' => 'attachment#inbox',        'url' => '/api/attachments/inbox',         'verb' => 'GET'],
		['name' => 'attachment#inboxSummary', 'url' => '/api/attachments/inbox/summary', 'verb' => 'GET'],
		['name' => 'attachment#inboxMove',    'url' => '/api/attachments/inbox/move',    'verb' => 'POST'],
		['name' => 'attachment#inboxDuplicates', 'url' => '/api/attachments/inbox/duplicates', 'verb' => 'GET'],
		['name' => 'attachment#inboxProposal', 'url' => '/api/attachments/inbox/{fileId}/proposal', 'verb' => 'POST'],
		['name' => 'attachment#inboxView',    'url' => '/api/attachments/inbox/{fileId}/view', 'verb' => 'GET'],
		['name' => 'attachment#link',         'url' => '/api/journal/{journalId}/attachments/link', 'verb' => 'POST'],
		['name' => 'attachment#index',    'url' => '/api/journal/{journalId}/attachments', 'verb' => 'GET'],
		['name' => 'attachment#create',   'url' => '/api/journal/{journalId}/attachments', 'verb' => 'POST'],
		['name' => 'attachment#view',     'url' => '/api/attachments/{id}/view',          'verb' => 'GET'],
		['name' => 'attachment#download', 'url' => '/api/attachments/{id}/download',       'verb' => 'GET'],
		['name' => 'attachment#destroy',  'url' => '/api/attachments/{id}',                'verb' => 'DELETE'],

		// Deep-Linking: vue-router (History-Mode, siehe src/router.js) haelt
		// den kompletten Navigationszustand in der URL - Reload oder ein
		// geteilter Link muss also serverseitig dieselbe SPA-Huelle liefern
		// wie die Startseite. Am Ende der Liste, damit die /api/*-Routen
		// oben weiter eindeutig Vorrang haben.
		['name' => 'page#catchAll', 'url' => '/{path}', 'verb' => 'GET', 'requirements' => ['path' => '.*']],
	],

	// Öffentliche Schnittstelle für Buchungsvorschläge anderer Apps (#321,
	// Spec §5) unter /ocs/v2.php/apps/vereinsbuchhaltung/api/v1 – Version und
	// Adresse meldet lib/Capabilities.php. Nur OCSController-Methoden.
	'ocs' => [
		['name' => 'proposalApi#accounts', 'url' => '/api/v1/accounts', 'verb' => 'GET'],
		['name' => 'proposalApi#costCenters', 'url' => '/api/v1/cost-centers', 'verb' => 'GET'],
		['name' => 'proposalApi#create', 'url' => '/api/v1/proposals', 'verb' => 'POST'],
		['name' => 'proposalApi#index', 'url' => '/api/v1/proposals', 'verb' => 'GET'],
		['name' => 'proposalApi#withdraw', 'url' => '/api/v1/proposals', 'verb' => 'DELETE'],
	],
];

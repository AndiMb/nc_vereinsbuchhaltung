import { generateUrl, getRootUrl } from '@nextcloud/router'
import { createRouter, createWebHistory } from 'vue-router'

// generateUrl() haengt "/index.php/" nur an, wenn die Seite gerade darueber
// geladen wurde - sonst muss die History-API ohne das Praefix rechnen.
const baseUrl = generateUrl('/apps/vereinsbuchhaltung/')
const withIndexPhp = window.location.pathname.startsWith(getRootUrl() + '/index.php')
const base = withIndexPhp ? baseUrl : baseUrl.replace('/index.php/', '/')

// App.vue rendert weiterhin alles selbst (v-show/data()); kein <router-view>
// mountet diese Komponente je - Routen brauchen aber trotzdem eine.
const RouteHost = { render: () => null }

export default createRouter({
	history: createWebHistory(base),
	routes: [
		{ path: '/', name: 'dashboard', component: RouteHost },

		{ path: '/bookings', name: 'bookings', component: RouteHost },
		{ path: '/bookings/unassigned', name: 'bookings-unassigned', component: RouteHost },
		{ path: '/bookings/open-items', name: 'bookings-open-items', component: RouteHost },
		{ path: '/bookings/rules', name: 'bookings-rules', component: RouteHost },
		{ path: '/bookings/reimbursements', name: 'bookings-reimbursements', component: RouteHost },
		{ path: '/bookings/donations', name: 'bookings-donations', component: RouteHost },

		{ path: '/invoices', name: 'invoices', component: RouteHost },
		{ path: '/invoices/:invoiceId(\\d+)', name: 'invoices-detail', component: RouteHost },

		{ path: '/accounts', name: 'accounts', component: RouteHost },
		{ path: '/accounts/new', name: 'accounts-new', component: RouteHost },
		{ path: '/accounts/:accountId(\\d+)', name: 'accounts-detail', component: RouteHost },
		{ path: '/accounts/:accountId(\\d+)/edit', name: 'accounts-edit', component: RouteHost },
		{ path: '/accounts/:accountId(\\d+)/reconcile', name: 'accounts-reconcile', component: RouteHost },

		{ path: '/reports', name: 'reports', component: RouteHost },
		{ path: '/reports/costcenters', name: 'reports-costcenters', component: RouteHost },
		// Kostenstellen an der Buchungszeile (Issue #7); 'costcenters' darueber sind die Auswertungsgruppen.
		{ path: '/reports/allocations', name: 'reports-allocations', component: RouteHost },
		{ path: '/reports/spheres', name: 'reports-spheres', component: RouteHost },
		{ path: '/reports/reserves', name: 'reports-reserves', component: RouteHost },
		{ path: '/reports/budget', name: 'reports-budget', component: RouteHost },
		{ path: '/reports/structure', name: 'reports-structure', component: RouteHost },
		{ path: '/reports/audit', name: 'reports-audit', component: RouteHost },

		{ path: '/members', name: 'members', component: RouteHost },
		// Mitglieder-Seite (MemberPage.vue): Aufnahme und Akte
		{ path: '/members/new', name: 'members-new', component: RouteHost },
		{ path: '/members/new-donor', name: 'members-donor-new', component: RouteHost },
		{ path: '/members/:memberId(\\d+)', name: 'members-detail', component: RouteHost },
		{ path: '/members/anniversaries', name: 'members-anniversaries', component: RouteHost },
		{ path: '/members/statistics', name: 'members-statistics', component: RouteHost },

		{ path: '/contributions/batch', name: 'contributions-batch', component: RouteHost },
		{ path: '/contributions/groups', name: 'contributions-groups', component: RouteHost },
		{ path: '/contributions/donations', name: 'contributions-donations', component: RouteHost },
		{ path: '/contributions', redirect: { name: 'contributions-batch' } },
		// Bis 0.65 standen die Mitglieder unter „Beiträge“ (#484): alte Lesezeichen und Links führen weiter ans Ziel.
		{ path: '/contributions/members/new', redirect: { name: 'members-new' } },
		{ path: '/contributions/members/new-donor', redirect: { name: 'members-donor-new' } },
		{ path: '/contributions/members/:memberId(\\d+)', redirect: { name: 'members-detail' } },
		{ path: '/contributions/anniversaries', redirect: { name: 'members-anniversaries' } },
		{ path: '/contributions/statistics', redirect: { name: 'members-statistics' } },

		// Self-Service ("Mein Beitrag", Spec §3.4) - eigene Route, damit
		// Personalunion-Nutzer (Rolle + Kontoverknüpfung) den Tab per Deep-Link
		// wiederfinden; für rein self-service-verknüpfte Konten ohne Rolle läuft
		// applyRoute() gar nicht erst (siehe App.vue::mounted()).
		{ path: '/self', name: 'self', component: RouteHost },
		{ path: '/self/reimbursements', name: 'self-reimbursements', component: RouteHost },
		{ path: '/self/invoices', name: 'self-invoices', component: RouteHost },

		{ path: '/:pathMatch(.*)*', name: 'not-found', component: RouteHost },
	],
})

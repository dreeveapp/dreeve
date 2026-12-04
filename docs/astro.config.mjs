// @ts-check
import { defineConfig } from 'astro/config';
import starlight from '@astrojs/starlight';
import starlightThemeRapide from 'starlight-theme-rapide';
import starlightImageZoom from 'starlight-image-zoom';
import starlightLinksValidator from 'starlight-links-validator';
import starlightOpenAPI, { openAPISidebarGroups } from 'starlight-openapi';
import starlightSidebarTopics from 'starlight-sidebar-topics';
import starlightLlmsTxt from 'starlight-llms-txt';
import remarkGemoji from 'remark-gemoji';

export default defineConfig({
	site: 'https://docs.dreeve.app',
	redirects: {
		'/integrations/garmin-connect': '/connectors/garmin-connect/',
		'/integrations/polar-flow': '/connectors/polar-flow-connector/',
		'/integrations/wahoo-connector': '/connectors/wahoo-connector/',
		'/integrations/hammerhead-connector': '/connectors/hammerhead-connector/',
		'/integrations/zepp-connector': '/connectors/zepp-connector/',
	},
	markdown: {
		remarkPlugins: [remarkGemoji],
	},
	integrations: [
		starlight({
			title: 'Dreeve',
			description: 'Dreeve is a self-hosted, open-source dashboard for your sports and fitness data',
			favicon: '/assets/images/logo.svg',
			logo: { src: './src/assets/logo.svg' },
			customCss: ['./src/styles/custom.css'],
			plugins: [
				starlightThemeRapide(),
				starlightImageZoom(),
				starlightLinksValidator({ errorOnLocalLinks: false }),
				starlightLlmsTxt({
					details: [
						'Important notes:',
						'',
						'- Dreeve was called "Statistics for Strava" before v5. Instructions written for v4 (e.g. a `config.yaml` file) no longer apply.',
						'- Dreeve runs as two Docker containers (`app` and `daemon`) that share the same volumes, defined in a `docker-compose.yml`.',
						'- Environment variables live in a `.env` file. All other configuration is done in the admin panel at `/admin`.',
						'- Changes to `.env` require recreating the containers (`docker compose up -d`), a restart is not enough.',
						'- Strava is optional. The default import mode is `files` (.fit, .tcx, .gpx); `stravaApi` imports from Strava.',
					].join('\n'),
					customSets: [
						{
							label: 'Getting started',
							description: 'installing a Dreeve instance and migrating from v4',
							paths: ['getting-started/**'],
						},
						{
							label: 'Maintenance',
							description: 'updating and backing up a Dreeve instance',
							paths: ['maintenance/**'],
						},
						{
							label: 'Importing activities',
							description: 'importing activities from files and from Strava',
							paths: ['importing/**'],
						},
						{
							label: 'Connectors',
							description: 'automatically getting activities from Garmin, Polar, Wahoo, Hammerhead, Zepp, COROS, Apple Health, Google Health, MyWhoosh, iGPSPORT and Intervals.icu into Dreeve',							paths: ['connectors/**'],
						},
						{
							label: 'Integrations',
							description: 'connecting Dreeve to AI providers, AI clients and notification services',
							paths: ['integrations/**'],
						},
						{
							label: 'Troubleshooting',
							description: 'common errors and how to fix them',
							paths: ['troubleshooting/**'],
						},
					],
					optionalLinks: [
						{
							label: 'HTTP API (OpenAPI 3.1)',
							url: 'https://docs.dreeve.app/api/openapi.yaml',
							description: 'the full OpenAPI specification of the Dreeve HTTP API',
						},
						{
							label: 'Releases',
							url: 'https://github.com/dreeveapp/dreeve/releases',
							description: 'changelog for every Dreeve version',
						},
					],
					customSelectors: { all: ['.sl-anchor-link'] },
				}),
				starlightOpenAPI([
					{
						base: 'api',
						schema: './src/schemas/dreeve-api.yaml',
						sidebar: { label: 'HTTP API', collapsed: false, operations: { badges: false } },
					},
				]),
				starlightSidebarTopics(
					[
						{
							label: 'Documentation',
							link: '/',
							icon: 'open-book',
							items: [
								{
									label: 'Getting Started',
									items: [
										{ slug: 'getting-started/prerequisites', label: 'Prerequisites' },
										{ slug: 'getting-started/installation', label: 'Installation' },
										{ slug: 'getting-started/installation-on-k8s', label: 'Installation on Kubernetes' },
										{ slug: 'getting-started/migrating-from-v4', label: 'Migrating from v4 to v5' },
									],
								},
								{
									label: 'Maintenance',
									items: [
										{ slug: 'maintenance/updates', label: 'Updates' },
										{ slug: 'maintenance/backup-and-restore', label: 'Backup & restore' },
									],
								},
								{
									label: 'Importing activities',
									items: [
										{ slug: 'importing/overview', label: 'Overview' },
										{ slug: 'importing/file-import', label: 'File import' },
										{ slug: 'importing/strava-import', label: 'Strava import' },
										{ slug: 'importing/strava-webhooks', label: 'Strava webhooks' },
										{ slug: 'importing/strava-challenges-and-trophies', label: 'Strava challenges and trophies' },
									],
								},
								{
									label: 'Connectors',
									items: [
										{ slug: 'connectors/overview', label: 'Overview' },
										{ slug: 'connectors/garmin-connect', label: 'Garmin Connect' },
										{ slug: 'connectors/polar-flow-connector', label: 'Polar Flow Connector' },
										{ slug: 'connectors/wahoo-connector', label: 'Wahoo Connector' },
										{ slug: 'connectors/hammerhead-connector', label: 'Hammerhead Connector' },
										{ slug: 'connectors/zepp-connector', label: 'Zepp Connector' },
										{ slug: 'connectors/coros-connector', label: 'COROS Connector' },
										{ slug: 'connectors/intervals-icu-connector', label: 'Intervals.icu Connector' },
										{ slug: 'connectors/apple-health', label: 'Apple Health', badge: { text: 'Community', variant: 'note' } },
										{ slug: 'connectors/google-health-sync', label: 'Google Health Sync', badge: { text: 'Community', variant: 'note' } },
										{ slug: 'connectors/mywhoosh-sync', label: 'MyWhoosh Sync', badge: { text: 'Community', variant: 'note' } },
										{ slug: 'connectors/igpsport-sync', label: 'iGPSPORT Sync', badge: { text: 'Community', variant: 'note' } },
									],
								},
								{
									label: 'Integrations',
									items: [
										{ slug: 'integrations/ai', label: 'AI assistant' },
										{ slug: 'integrations/mcp', label: 'MCP server' },
										{ slug: 'integrations/single-sign-on', label: 'Single sign-on (OIDC)' },
										{ slug: 'integrations/notifications', label: 'Notifications' },
									],
								},
								{
									label: 'Troubleshooting',
									items: [
										{ slug: 'troubleshooting/faq', label: 'FAQ' },
										{ slug: 'troubleshooting/logs', label: 'Logs' },
										{ slug: 'troubleshooting/clearing-the-cache', label: 'Clearing the cache' },
										{ slug: 'troubleshooting/import-build-fails', label: 'Import fails with syntax error' },
										{ slug: 'troubleshooting/strava-api-errors', label: 'Strava API errors' },
										{ slug: 'troubleshooting/shoutrrr-notifications', label: 'Notification issues' },
									],
								},
								{
									label: 'Development',
									items: [
										{ slug: 'development/local-development', label: 'Local development' },
										{ slug: 'development/locales-and-translations', label: 'Locales and translations' },
									],
								},
								{
									label: 'Community & Contributions',
									items: [{ slug: 'community/feature-requests', label: 'Feature requests' }],
								},
								{ label: 'Changelog', link: 'https://github.com/dreeveapp/dreeve/releases' },
							],
						},
						{
							label: 'API specifications',
							id: 'api',
							link: '/api/',
							icon: 'puzzle',
							items: [...openAPISidebarGroups],
						},
					],
					{ topics: { api: ['/api/**'] }},
				),
			],
			social: [
				{ icon: 'rocket', label: 'Live demo', href: 'https://demo.dreeve.app/' },
				{ icon: 'discord', label: 'Discord', href: 'https://discord.gg/p4zpZyCHNc' },
				{ icon: 'github', label: 'GitHub', href: 'https://github.com/dreeveapp/dreeve' },
			],
			head: [
				{
					tag: 'script',
					attrs: {
						defer: true,
						src: 'https://analytics.robiningelbrecht.be/script.js',
						'data-website-id': '38bb383d-32cf-4d59-aaa2-b6eceaa245e2',
						'data-domains': 'docs.dreeve.app',
					},
				},
			],
		}),
	],
});

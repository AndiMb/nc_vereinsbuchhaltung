import { getContainer, runExec, runOcc } from '@nextcloud/e2e-test-server'

// KI-Anbieter für die Kontovorschläge (#5): eine winzige App im Container der
// Testinstanz, die sich bei Nextclouds TaskProcessing als Textanbieter
// anmeldet. Sie antwortet fest statt mit einem Modell, sonst läuft alles wie
// im Betrieb: Aufgabe anlegen, Hintergrundjob, Antwort abholen.

const APP = 'vbhfakeai'
const PROMPT_FILE = '/tmp/vbh-e2e-prompt.txt'

const FILES = {
	'appinfo/info.xml': `<?xml version="1.0"?>
<info>
	<id>${APP}</id><name>Fake AI</name><summary>E2E</summary><description>E2E</description>
	<version>1.0.0</version><licence>agpl</licence><author>E2E</author><namespace>VbhFakeAi</namespace>
	<category>tools</category>
	<dependencies><nextcloud min-version="33" max-version="99"/></dependencies>
</info>
`,
	'lib/AppInfo/Application.php': `<?php
namespace OCA\\VbhFakeAi\\AppInfo;

use OCP\\AppFramework\\App;
use OCP\\AppFramework\\Bootstrap\\IBootContext;
use OCP\\AppFramework\\Bootstrap\\IBootstrap;
use OCP\\AppFramework\\Bootstrap\\IRegistrationContext;

class Application extends App implements IBootstrap {
	public function __construct() {
		parent::__construct('${APP}');
	}

	public function register(IRegistrationContext $context): void {
		$context->registerTaskProcessingProvider(\\OCA\\VbhFakeAi\\Provider::class);
	}

	public function boot(IBootContext $context): void {
	}
}
`,
	// Zahlungspartner „Unklar …“ bekommt kein Konto, alle anderen das Konto 5000.
	// Der Satz und der Codezaun um das JSON sind Absicht: so antworten echte Modelle.
	'lib/Provider.php': `<?php
namespace OCA\\VbhFakeAi;

use OCP\\TaskProcessing\\ISynchronousProvider;
use OCP\\TaskProcessing\\TaskTypes\\TextToText;

class Provider implements ISynchronousProvider {
	public function getId(): string { return '${APP}-text'; }
	public function getName(): string { return 'Fake AI'; }
	public function getTaskTypeId(): string { return TextToText::ID; }
	public function getExpectedRuntime(): int { return 1; }
	public function getOptionalInputShape(): array { return []; }
	public function getOptionalOutputShape(): array { return []; }
	public function getInputShapeEnumValues(): array { return []; }
	public function getInputShapeDefaults(): array { return []; }
	public function getOptionalInputShapeEnumValues(): array { return []; }
	public function getOptionalInputShapeDefaults(): array { return []; }
	public function getOutputShapeEnumValues(): array { return []; }
	public function getOptionalOutputShapeEnumValues(): array { return []; }

	public function process(?string $userId, array $input, callable $reportProgress): array {
		file_put_contents('${PROMPT_FILE}', $input['input']);
		$suggestions = [];
		foreach (explode("\\n", $input['input']) as $line) {
			$data = json_decode($line, true);
			if (isset($data['direction'])) {
				$suggestions[] = ['ref' => $data['ref'], 'account' => str_starts_with($data['partner'], 'Unklar') ? null : '5000'];
			}
		}
		return ['output' => "Sure!\\n\`\`\`json\\n" . json_encode(['suggestions' => $suggestions]) . "\\n\`\`\`"];
	}
}
`,
}

const sh = (script) => runExec(['sh', '-c', script], { container: getContainer() })

export async function startFakeAi() {
	for (const [path, content] of Object.entries(FILES)) {
		const target = `apps/${APP}/${path}`
		await sh(`mkdir -p "$(dirname ${target})" && echo '${Buffer.from(content).toString('base64')}' | base64 -d > ${target}`)
	}
	await runOcc(['app:enable', APP], { container: getContainer() })
}

export async function stopFakeAi() {
	await runOcc(['app:disable', APP], { container: getContainer(), failOnError: false })
	await sh(`rm -rf apps/${APP} ${PROMPT_FILE}`)
}

/** Bearbeitet wartende KI-Aufgaben. Ohne Job hat Nextcloud sie schon selbst erledigt. */
export async function runAiTasks() {
	const container = getContainer()
	const { stdout } = await runOcc(['background-job:list', '--output', 'json'], { container })
	const job = JSON.parse(stdout).find((j) => (j.class || '').includes('TaskProcessing\\SynchronousBackgroundJob'))
	if (job) { await runOcc(['background-job:execute', String(job.id), '--force-execute'], { container }) }
}

/** Der Text, den der Anbieter zuletzt bekam. */
export async function lastPrompt() {
	return (await sh(`cat ${PROMPT_FILE}`)).stdout
}

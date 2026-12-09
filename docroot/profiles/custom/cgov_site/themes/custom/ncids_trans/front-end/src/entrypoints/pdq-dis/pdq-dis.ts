import './pdq-dis.scss';

import cgdpArticleBodyInit from '../../lib/components/cgdp-article-body';
import cgdpDefinitionInit from '../../lib/components/cgdp-definition';
import cgdpRelatedResourcesInit from '../../lib/components/cgdp-related-resources';
import { bodyLinkAnalyticsHelper } from '../../lib/core/analytics/inner-page-analytics-tracker';

declare global {
	/** This is the general CDE Configuration Information. */
	interface CDEConfig_General {
		/** This is the media server URL. */
		mediaServer: string;
	}

	/** This is our configuration object that Drupal places in the head. */
	interface CDEConfig {
		/** This is the general page information. */
		general: CDEConfig_General;
	}
}

const onDOMContentLoaded = () => {
	initializePdqAudio();
	cgdpArticleBodyInit();
	initializePdqDisFieldLinkTracking();
	cgdpDefinitionInit(true);
	cgdpRelatedResourcesInit();
};

document.addEventListener('DOMContentLoaded', onDOMContentLoaded);

const PDQ_DIS_TRACKED_FIELDS = [
	{
		selector: '.cgdp-field-drugs-in-combination',
		componentType: 'Drugs in Combination',
	},
	{
		selector: '.cgdp-field-fda-information-url',
		componentType: 'FDA Information',
	},
];

// Find pronunciation blocks on the page and wire up their auidio playback.
const initializePdqAudio = () => {
	const server = window.CDEConfig?.general?.mediaServer;

	if (!server) return;

	const pronunciations = document.querySelectorAll<HTMLElement>(
		'[data-pdq-pronunciation]'
	);

	pronunciations.forEach((pronunciation) => {
		const audioEl =
			pronunciation.querySelector<HTMLAudioElement>('[data-pdq-audio]');
		const buttonEl = pronunciation.querySelector<HTMLButtonElement>(
			'[data-pdq-audio-trigger]'
		);

		const audioId =
			audioEl?.dataset.pdqAudioId?.replace(/^CDR0+/i, '').replace(/\D/g, '') ??
			'';

		if (!audioEl || !buttonEl || !audioId) return;

		audioEl.src = `${server}/pdq/media/audio/${audioId}.mp3`;
		buttonEl.addEventListener('click', () => {
			audioEl.currentTime = 0;
			audioEl.play().catch((error) => {
				console.error('Unable to play PDQ pronunciation audio.', error);
			});
		});
	});
};

/** Adds WYSIWYG link analytics to the tracked PDQ DIS fields. */
export const initializePdqDisFieldLinkTracking = (): void => {
	const pdqDisBody = document.querySelector<HTMLElement>('.cgdp-pdq-dis');
	if (!pdqDisBody || pdqDisBody.dataset.eddlFieldLinkAnalyticsInit === 'true') {
		return;
	}

	PDQ_DIS_TRACKED_FIELDS.forEach(({ selector, componentType }) => {
		bodyLinkAnalyticsHelper(pdqDisBody, 0, {
			selector,
			componentType,
			maxLinkTextLength: 50,
		});
	});

	pdqDisBody.dataset.eddlFieldLinkAnalyticsInit = 'true';
};

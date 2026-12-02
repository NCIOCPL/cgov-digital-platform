import { trackOther } from '../../core/analytics/eddl-util';

/**
 * Enum for the type of link.
 */
enum LinkTypes {
	/** For external links */
	External = 'External',
	/** For mailto links */
	Email = 'Email',
	/** For internal links (managed and unmanaged) */
	Internal = 'Internal',
	/** For glossified links */
	Glossified = 'Glossified',
	/** For managed media links */
	Media = 'Media',
	/** For any other link with a protocol */
	Other = 'Other',
}

/** Configuration for body link analytics. */
export interface BodyLinkAnalyticsOptions {
	/** Selector for the content blocks containing the links to track. */
	selector?: string;
	/** Analytics component type for tracked links. */
	componentType?: string;
	/** Optional maximum length for the tracked link text. */
	maxLinkTextLength?: number;
}

/**
 * Gets the analytics type for a link.
 * @param link the link that was clicked.
 * @returns the type
 */
const getLinkType = (link: HTMLAnchorElement): LinkTypes => {
	if (link.classList.contains('cgdp-definition-link')) {
		return LinkTypes.Glossified;
	}

	switch (link.protocol) {
		case 'http:':
		case 'https:': {
			if (link.hostname === window.location.hostname) {
				if (link.dataset.entityType === 'media') {
					return LinkTypes.Media;
				} else {
					return LinkTypes.Internal;
				}
			} else {
				return LinkTypes.External;
			}
		}
		case 'mailto:':
			return LinkTypes.Email;
		default:
			return LinkTypes.Other;
	}
};

/**
 * Body Link Click Handler
 * @param totalLinks
 * @param sectionIndex
 * @param componentType
 * @param maxLinkTextLength
 * @returns
 */
const bodyLinkClickHandler =
	(
		totalLinks: HTMLAnchorElement[],
		sectionIndex: number,
		componentType: string,
		maxLinkTextLength?: number
	) =>
	(evt: Event) => {
		const target = evt.currentTarget as HTMLAnchorElement;
		const analyticsEventName = 'Inner:WYSIWYG:LinkClick';
		const linkType = getLinkType(target);
		const rawLinkText = target.textContent?.trim() || '_ERROR_';
		const linkText =
			maxLinkTextLength === undefined
				? rawLinkText
				: rawLinkText.slice(0, maxLinkTextLength);
		const linkPosition = totalLinks.indexOf(target) + 1;

		const trackingObject = {
			location: 'Body',
			componentType,
			linkType,
			linkText,
			totalLinks: totalLinks.length,
			sectionIndex: sectionIndex + 1,
			linkPosition,
		};
		trackOther(analyticsEventName, analyticsEventName, trackingObject);
	};

/**
 * Body Link Analytics Helper
 * @param bodySection
 * @param sectionIndex
 * @param options
 */
export const bodyLinkAnalyticsHelper = (
	bodySection: HTMLElement,
	sectionIndex: number,
	{
		selector = '.usa-prose--ncids-full-html',
		componentType = 'WYSIWYG',
		maxLinkTextLength,
	}: BodyLinkAnalyticsOptions = {}
) => {
	const wysiwygBlocks = bodySection.querySelectorAll(
		selector
	) as NodeListOf<HTMLElement>;

	wysiwygBlocks.forEach((block) => {
		const allLinks = Array.from(
			block.querySelectorAll('a')
		) as HTMLAnchorElement[];

		const filteredLinks = allLinks.filter((link) => {
			return !link.closest('[data-embed-button]');
		});

		filteredLinks.forEach((link) => {
			link.addEventListener(
				'click',
				bodyLinkClickHandler(
					filteredLinks,
					sectionIndex,
					componentType,
					maxLinkTextLength
				)
			);
		});
	});
};

import {onCLS, onINP, onLCP} from './web-vitals/web-vitals.js';

export function measure(cfg, viewport, arm) {
	let lcp = null, cls = null, inp = null, winner = 'other', sent = false;
	const originalNavigation = metric => metric.navigationType !== 'back-forward-cache';
	onCLS(metric => { if (originalNavigation(metric)) cls = metric.value; }, {reportAllChanges: true});
	onINP(metric => { if (originalNavigation(metric)) inp = metric.value; }, {reportAllChanges: true});
	onLCP(metric => {
		if (!originalNavigation(metric)) return;
		lcp = metric.value;
		const entry = metric.entries[metric.entries.length - 1];
		const el = entry?.element;
		winner = el?.tagName === 'IMG' && el.hasAttribute('data-gtp-lcp-slot')
			? 'img-' + el.dataset.gtpLcpSlot : el && !entry.url && el.tagName !== 'VIDEO' ? 'text' : 'other';
	}, {reportAllChanges: true});

	function finish() {
		if (sent || lcp === null || navigator.globalPrivacyControl || navigator.doNotTrack === '1' ||
			(typeof window.wp_has_consent === 'function' && !window.wp_has_consent('statistics'))) return;
		sent = true;
		const body = JSON.stringify({template: cfg.template, epoch: cfg.epoch, token: cfg.token,
			viewport, arm, winner, lcp: Math.round(lcp), cls: cls === null ? null : Math.round(cls * 1000),
			inp: inp === null ? null : Math.round(inp)});
		fetch(cfg.endpoint, {method:'POST', credentials:'omit', referrerPolicy:'no-referrer',
			keepalive:true, headers:{'Content-Type':'application/json'}, body}).catch(() => {});
	}
	document.addEventListener('visibilitychange', () => {
		if (document.visibilityState === 'hidden') queueMicrotask(finish);
	});
	window.addEventListener('pagehide', () => queueMicrotask(finish), {once:true});
}

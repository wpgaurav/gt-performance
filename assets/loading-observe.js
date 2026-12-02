/* Only sampled visible visits fetch the measurement module. */
(() => {
	const cfg = JSON.parse(document.currentScript.dataset.gtperfLoading);
	if (document.visibilityState !== 'visible' || document.prerendering || !window.PerformanceObserver ||
		navigator.globalPrivacyControl || navigator.doNotTrack === '1' || Math.random() >= cfg.rate ||
		(typeof window.wp_has_consent === 'function' && !window.wp_has_consent('statistics')) ||
		new URL(cfg.endpoint, location.href).origin !== location.origin) return;
	import(cfg.collector).then(module => module.measure(cfg,
		matchMedia('(max-width: 782px)').matches ? 'mobile' : 'desktop', 'observe')).catch(() => {});
})();
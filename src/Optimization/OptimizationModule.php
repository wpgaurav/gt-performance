<?php
/**
 * Frontend optimization pipeline.
 *
 * @package GTPerformance
 */

declare(strict_types=1);

namespace GTPerformance\Optimization;

use GTPerformance\Contracts\Module;
use GTPerformance\Core\Logger;
use GTPerformance\Optimization\Css\UnusedCssOptimizer;

final class OptimizationModule implements Module {
	private UnusedCssOptimizer $css;
	private MediaOptimizer $media;
	private JavaScriptOptimizer $javascript;
	private ImageVariantGenerator $images;
	private FontOptimizer $fonts;
	private EmbedOptimizer $embeds;

	public function __construct( Logger $logger ) {
		$this->css        = new UnusedCssOptimizer( $logger );
		$this->media      = new MediaOptimizer();
		$this->javascript = new JavaScriptOptimizer();
		$this->images     = new ImageVariantGenerator( $logger );
		$this->fonts      = new FontOptimizer( $logger );
		$this->embeds     = new EmbedOptimizer();
	}

	public function register(): void {
		// Before WordPress parses the request, so the page renders as a visitor's would.
		UnusedCssOptimizer::claimGeneratorRequest();
		add_action( 'init', array( new JavaScriptMinifier(), 'serve' ), -100 );
		add_filter( 'gt_performance_html', array( $this, 'optimize' ), 10 );
		add_filter( 'wp_generate_attachment_metadata', array( $this->images, 'enqueue' ), 20, 2 );
		add_action( ImageVariantGenerator::JOB_HOOK, array( $this->images, 'generateQueued' ) );
		add_action( FontOptimizer::JOB_HOOK, array( $this->fonts, 'localizeQueued' ) );
		add_action( UnusedCssOptimizer::JOB_HOOK, array( $this->css, 'generateQueued' ) );
		if ( 'off' !== \GTPerformance\Core\Settings::get( 'delivery.mode', 'off' ) ) {
			add_filter( 'gt_performance_html', array( new TemplateLoading(), 'transform' ), 90 );
			add_action( 'rest_api_init', array( LoadingMetrics::class, 'register' ) );
		}
		add_action( \GTPerformance\Cache\GarbageCollector::HOOK, array( LoadingMetrics::class, 'expire' ) );
		( new DictionaryDelivery() )->register();
		( new SpeculationPolicy() )->register();
	}

	public function optimize( string $html ): string {
		if ( $this->stageEnabled( 'css' ) ) {
			$html = $this->css->optimize( $html );
		}
		if ( $this->stageEnabled( 'javascript' ) ) {
			$html = $this->javascript->optimize( $html );
		}
		if ( $this->stageEnabled( 'media' ) ) {
			$html = $this->media->optimize( $html );
		}
		if ( $this->stageEnabled( 'images' ) ) {
			$html = $this->images->rewriteHtml( $html );
		}
		if ( $this->stageEnabled( 'fonts' ) ) {
			$html = $this->fonts->optimize( $html );
		}
		if ( $this->stageEnabled( 'embeds' ) ) {
			$html = $this->embeds->optimize( $html );
		}

		return apply_filters( 'gt_performance_optimized_html', $html );
	}

	private function stageEnabled( string $stage ): bool {
		if ( \GTPerformance\Core\SafeMode::active() ) {
			return false;
		}

		return (bool) apply_filters( 'gt_performance_optimize_stage', true, $stage );
	}
}

<?php
/**
 * Conservative JavaScript loading optimization.
 *
 * Decisions come from ScriptPlan, which reads WordPress's script registry
 * (dependencies and inline code) rather than guessing from URLs. Registered
 * scripts are matched to their tags by the `{handle}-js` id WordPress prints.
 *
 * @package GTPerformance
 */

declare(strict_types=1);

namespace GTPerformance\Optimization;

use GTPerformance\Core\Settings;

final class JavaScriptOptimizer {
	/** Sources whose names signal checkout or payment code. */
	private const COMMERCE = array( 'checkout', 'payment', 'cart' );

	public function optimize( string $html ): string {
		$override = PageOverrides::javascript();
		$defer    = (bool) Settings::get( 'javascript.defer', false ) && 'off' !== $override;
		$delay    = (bool) Settings::get( 'javascript.delay', false ) && ! in_array( $override, array( 'off', 'no_delay' ), true );
		$minify   = (bool) Settings::get( 'javascript.minify', false );
		if ( ( ! $defer && ! $delay && ! $minify ) || ! class_exists( '\\WP_HTML_Tag_Processor' ) ) {
			return $html;
		}

		$exclusions = array_map( 'strval', (array) apply_filters( 'gt_performance_javascript_exclusions', array_map( 'strval', (array) Settings::get( 'javascript.exclusions', array() ) ) ) );
		$patterns   = array_map( 'strval', (array) Settings::get( 'javascript.delay_patterns', array() ) );
		$excluded   = fn ( string $src ): bool => $this->matches( $src, $exclusions ) || $this->matches( $src, self::COMMERCE );
		$selected   = fn ( string $src ): bool => $this->matches( $src, $patterns );
		$staged     = $delay && Settings::get( 'javascript.staged', false );
		$handles    = (array) Settings::get( 'javascript.ready_handles', array() );
		$ready      = static fn( string $handle, string $src ): bool => in_array( $handle, $handles, true ) || 1 === preg_match( '~(?:^|[/_.-])(?:menu|navigation|form|forms|checkout|cart|payment)(?:[/_.?&-]|$)~i', $handle . '/' . $src );
		$plan       = ScriptPlan::build( self::protectJquery( self::registry( $staged ), $html ), $defer, $delay, $excluded, $selected, $staged ? $ready : null );

		$processor  = new \WP_HTML_Tag_Processor( $html );
		$hasDelayed = false;
		$unregistered   = 0;

		while ( $processor->next_tag( array( 'tag_name' => 'SCRIPT' ) ) ) {
			$src  = (string) $processor->get_attribute( 'src' );
			$type = strtolower( (string) $processor->get_attribute( 'type' ) );
			if ( '' === $src || ! in_array( $type, array( '', 'text/javascript', 'application/javascript' ), true ) ) {
				continue;
			}

			$id     = (string) $processor->get_attribute( 'id' );
			$handle = str_ends_with( $id, '-js' ) ? substr( $id, 0, -3 ) : '';
			if ( isset( $plan[ $handle ] ) ) {
				$action = $plan[ $handle ]['action'];
			} else {
				// Not registered with WordPress: ordering unknown. Delay only on explicit selection.
				$action = $delay && ! $staged && $selected( $src ) && ! $excluded( $src ) ? ScriptPlan::DELAY : ScriptPlan::KEEP;
				++$unregistered;
			}
			if ( $excluded( $src ) && ScriptPlan::KEEP === $action ) {
				continue;
			}

			if ( $minify && null === $processor->get_attribute( 'integrity' ) ) {
				$minified = ( new JavaScriptMinifier() )->minifiedUrl( $src );
				if ( null !== $minified ) {
					$src = $minified;
					$processor->set_attribute( 'src', $src );
				}
			}

			if ( ScriptPlan::DELAY === $action ) {
				$processor->set_attribute( 'data-gtp-src', $src );
				$processor->set_attribute( 'type', 'text/gtp-delayed' );
				$processor->remove_attribute( 'src' );
				$processor->remove_attribute( 'defer' );
				$hasDelayed = true;
			} elseif ( ScriptPlan::DEFER === $action && null === $processor->get_attribute( 'async' ) ) {
				$processor->set_attribute( 'defer', '' );
			}
		}

		$output = $processor->get_updated_html();
		if ( $hasDelayed ) {
			$output = self::beforeBodyEnd( $output, BufferedAssets::script( $staged ? 'staged' : 'delay' ) );
		}
		if ( (bool) Settings::get( 'debug', false ) ) {
			$output = self::beforeBodyEnd( $output, self::explanation( $plan, $unregistered, $override ) );
		}

		return $output;
	}

	/**
	 * Keep jQuery, and every script built on it, in place when raw inline code uses it.
	 *
	 * Only inline code registered with wp_add_inline_script() was checked. A theme or
	 * plugin that echoes <script>jQuery(...)</script> into the page threw "jQuery is
	 * not defined" once jQuery was deferred past it. The page is here, so look.
	 *
	 * @param array<string, array{src:string,deps:list<string>,after:bool}> $scripts Registry.
	 * @return array<string, array{src:string,deps:list<string>,after:bool}>
	 */
	public static function protectJquery( array $scripts, string $html ): array {
		if ( ! isset( $scripts['jquery'] ) && ! isset( $scripts['jquery-core'] ) ) {
			return $scripts;
		}
		if ( ! preg_match_all( '#<script\b([^>]*)>(.*?)</script\s*>#is', $html, $tags, PREG_SET_ORDER ) ) {
			return $scripts;
		}

		$uses = false;
		foreach ( $tags as $tag ) {
			$attributes = $tag[1];
			if ( preg_match( '#(?<![\w-])src\s*=#i', $attributes ) ) {
				continue;
			}
			if ( preg_match( '#(?<![\w-])type\s*=\s*["\']?([^"\'\s>]+)#i', $attributes, $type ) && ! in_array( strtolower( $type[1] ), array( 'text/javascript', 'application/javascript', 'module' ), true ) ) {
				continue;
			}
			// Registered inline code is already part of the plan.
			if ( preg_match( '#(?<![\w-])id\s*=\s*["\'][^"\']*-js-(?:after|before|extra|translations)["\']#i', $attributes ) ) {
				continue;
			}
			if ( preg_match( '/\bjQuery\b|(?<![\w$.])\$\s*\(|(?<![\w$.])\$\.\w/', $tag[2] ) ) {
				$uses = true;
				break;
			}
		}
		if ( ! $uses ) {
			return $scripts;
		}

		// jQuery and everything that depends on it, directly or not.
		$keep    = array_fill_keys( array( 'jquery', 'jquery-core', 'jquery-migrate' ), true );
		$changed = true;
		while ( $changed ) {
			$changed = false;
			foreach ( $scripts as $handle => $script ) {
				if ( ! isset( $keep[ $handle ] ) && array_intersect( $script['deps'], array_keys( $keep ) ) ) {
					$keep[ $handle ] = true;
					$changed         = true;
				}
			}
		}
		foreach ( array_keys( $keep ) as $handle ) {
			if ( isset( $scripts[ $handle ] ) ) {
				$scripts[ $handle ]['after'] = true;
			}
		}

		return $scripts;
	}

	/**
	 * Printed registered scripts in print order.
	 *
	 * @return array<string, array{src:string,deps:list<string>,after:bool}>
	 */
	private static function registry( bool $staged ): array {
		$scripts  = wp_scripts();
		$registry = array();
		foreach ( (array) $scripts->done as $handle ) {
			$handle = (string) $handle;
			$item   = $scripts->registered[ $handle ] ?? null;
			if ( ! $item instanceof \_WP_Dependency ) {
				continue;
			}
			// Aliases such as `jquery` have no source and no tag of their own, but they
			// carry dependency edges and inline code: `jquery-js-after` runs right after
			// jquery-core and jquery-migrate, so neither may be deferred past it.
			$registry[ $handle ] = array(
				'src'  => is_string( $item->src ) ? $item->src : '',
				'deps' => array_values( array_map( 'strval', (array) $item->deps ) ),
				'after' => array() !== array_filter( (array) $scripts->get_data( $handle, 'after' ) ) || ( $staged && array() !== array_filter( (array) $scripts->get_data( $handle, 'before' ) ) ),
			);
		}

		return $registry;
	}

	/**
	 * @param array<string, array{action:string,reason:string}> $plan Plan.
	 */
	private static function explanation( array $plan, int $unregistered, string $override ): string {
		$lines = array( 'GT Performance JavaScript decisions' . ( '' !== $override ? ' (page override: ' . $override . ')' : '' ) . ':' );
		foreach ( $plan as $handle => $decision ) {
			$lines[] = $handle . ': ' . $decision['action'] . ' - ' . $decision['reason'];
		}
		if ( $unregistered > 0 ) {
			$lines[] = $unregistered . ' script(s) not registered with WordPress were not deferred; delayed only if selected.';
		}

		return "\n<!-- " . str_replace( '--', '- -', implode( "\n", $lines ) ) . " -->\n";
	}

	private static function beforeBodyEnd( string $html, string $insert ): string {
		$position = strripos( $html, '</body>' );

		return false === $position ? $html . $insert : substr( $html, 0, $position ) . $insert . substr( $html, $position );
	}

	/**
	 * @param list<string> $needles Substrings.
	 */
	private function matches( string $src, array $needles ): bool {
		foreach ( $needles as $needle ) {
			if ( '' !== $needle && str_contains( $src, $needle ) ) {
				return true;
			}
		}

		return false;
	}
}

<?php
/**
 * Finds signs that content is out of date.
 *
 * @package Fresqora
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pure analysis of a title and content. Nothing is stored here, which keeps it easy to test.
 */
class Fresqora_Analyzer {

	/**
	 * Issue codes with their score weight.
	 *
	 * @return array
	 */
	public static function weights() {
		return array(
			'overdue'      => 30,
			'due_soon'     => 10,
			'title_year'   => 45,
			'dated_phrase' => 15,
			'expired_date' => 20,
			'relative'     => 3,
		);
	}

	/**
	 * Labels and help text for each issue code.
	 *
	 * @return array
	 */
	public static function labels() {
		return array(
			'overdue'      => array( __( 'Review is overdue', 'fresqora' ), __( 'The review date has passed. Read the content, update what changed and mark it as reviewed.', 'fresqora' ) ),
			'due_soon'     => array( __( 'Review due soon', 'fresqora' ), __( 'Plan a short review so the content stays accurate.', 'fresqora' ) ),
			'title_year'   => array( __( 'Past year in the title', 'fresqora' ), __( 'Titles like "Best tools 2024" look outdated in search results. Update the content first, then the year.', 'fresqora' ) ),
			'dated_phrase' => array( __( 'Dated phrase', 'fresqora' ), __( 'Phrases such as "as of 2023" or "updated for 2024" tell readers the information may be old.', 'fresqora' ) ),
			'expired_date' => array( __( 'Date has passed', 'fresqora' ), __( 'This date is presented as upcoming or as a deadline, but it is already in the past.', 'fresqora' ) ),
			'relative'     => array( __( 'Time-relative wording', 'fresqora' ), __( 'Words like "this year", "currently" or "coming soon" age quickly. Check that they are still true or use a specific date.', 'fresqora' ) ),
		);
	}

	/**
	 * Words that make a year in a title time-bound.
	 *
	 * @return string[]
	 */
	public static function title_cues() {
		/* translators: Comma-separated words that, next to a year in a title, mean the title is about that year. Keep the English words and add your language. */
		$words = __( 'best, top, guide, review, reviews, update, updated, edition, trends, predictions, ultimate, complete, checklist, vs, tips, ideas, deals, price, prices, ranking, rankings, list, calendar, schedule, new', 'fresqora' );
		/**
		 * Filters the words that make a year in a title time-bound. Words are lowercase.
		 *
		 * @param string[] $list Words.
		 */
		return array_values( array_unique( (array) apply_filters( 'fresqora_title_cues', self::word_list( $words ) ) ) );
	}

	/**
	 * Words that present a date as upcoming or as a deadline.
	 *
	 * @return string[]
	 */
	public static function future_cues() {
		/* translators: Comma-separated words that show a date is in the future or is a deadline. Keep the English words and add your language. */
		$words = __( 'will, upcoming, join us, register, registration, sign up, deadline, until, ends, ending, expires, expiring, valid until, valid through, starts, starting, coming, launches, launching, book by, book now, save the date, early bird, before, apply by, offer, sale', 'fresqora' );
		/**
		 * Filters the words that present a date as upcoming or as a deadline. Words are lowercase.
		 *
		 * @param string[] $list Words or phrases.
		 */
		return array_values( array_unique( (array) apply_filters( 'fresqora_future_cues', self::word_list( $words ) ) ) );
	}

	/**
	 * Words that age quickly.
	 *
	 * @return string[]
	 */
	public static function relative_terms() {
		/* translators: Comma-separated words or phrases that are only true for a short time. Keep the English words and add your language. */
		$words = __( 'this year, next year, last year, this month, next month, currently, right now, at the moment, coming soon, upcoming, recently, nowadays, brand new, latest version, new feature, at the time of writing', 'fresqora' );
		/**
		 * Filters the time-relative words and phrases. Words are lowercase.
		 *
		 * @param string[] $list Words or phrases.
		 */
		return array_values( array_unique( (array) apply_filters( 'fresqora_relative_terms', self::word_list( $words ) ) ) );
	}

	/**
	 * Splits and filters a translatable word list.
	 *
	 * @param string $words Comma-separated words.
	 * @return string[]
	 */
	private static function word_list( $words ) {
		return array_values( array_filter( array_map( 'trim', explode( ',', strtolower( $words ) ) ) ) );
	}

	/**
	 * Builds a case-insensitive alternation for a word list.
	 *
	 * @param string[] $words Words.
	 * @return string
	 */
	private static function alternation( array $words ) {
		usort(
			$words,
			function ( $a, $b ) {
				return strlen( $b ) - strlen( $a );
			}
		);
		$parts = array();
		foreach ( $words as $word ) {
			$parts[] = str_replace( '\ ', '\s+', preg_quote( $word, '/' ) );
		}
		return implode( '|', $parts );
	}

	/**
	 * Month names (English and site language) mapped to month numbers.
	 *
	 * @return array
	 */
	public static function months() {
		global $wp_locale;
		$english = array( 'january', 'february', 'march', 'april', 'may', 'june', 'july', 'august', 'september', 'october', 'november', 'december' );
		$months  = array();
		foreach ( $english as $i => $name ) {
			$months[ $name ] = $i + 1;
			if ( 'may' !== $name ) {
				$months[ substr( $name, 0, 3 ) ] = $i + 1;
			}
		}
		$months['sept'] = 9;
		if ( $wp_locale instanceof WP_Locale ) {
			foreach ( $wp_locale->month as $num => $name ) {
				$months[ function_exists( 'mb_strtolower' ) ? mb_strtolower( $name ) : strtolower( $name ) ] = (int) $num;
			}
		}
		return $months;
	}

	/**
	 * Turns HTML into plain text.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function to_text( $html ) {
		$html = preg_replace( '#<(script|style)\b[^>]*>.*?</\1>#is', ' ', (string) $html );
		$html = preg_replace( '#<(?:br|/p|/h[1-6]|/li|/div|/td|/th|/blockquote|/figcaption)\b[^>]*>#i', "\n", $html );
		$text = html_entity_decode( wp_strip_all_tags( strip_shortcodes( $html ) ), ENT_QUOTES, 'UTF-8' );
		$text = preg_replace( '/[ \t\x{00A0}]+/u', ' ', $text );
		return trim( preg_replace( '/\s*\n\s*/', "\n", $text ) );
	}

	/**
	 * Short text around a match.
	 *
	 * @param string $text   Text.
	 * @param int    $offset Byte offset.
	 * @param int    $length Byte length.
	 * @return string
	 */
	private static function snippet( $text, $offset, $length ) {
		$sentence = self::sentence( $text, $offset, $length );
		$prefix   = '';
		$suffix   = '';
		if ( strlen( $sentence ) > $length + 180 ) {
			// Long sentence: keep the text around the match.
			$at       = strpos( $sentence, substr( $text, $offset, $length ) );
			$start    = max( 0, (int) $at - 80 );
			$prefix   = $start > 0 ? '…' : '';
			$suffix   = $start + $length + 180 < strlen( $sentence ) ? '…' : '';
			$sentence = substr( $sentence, $start, $length + 180 );
		}
		$sentence = function_exists( 'mb_convert_encoding' ) ? mb_convert_encoding( $sentence, 'UTF-8', 'UTF-8' ) : $sentence;
		return $prefix . trim( preg_replace( '/\s+/', ' ', (string) $sentence ) ) . $suffix;
	}

	/**
	 * The sentence around a match, so words from neighbouring sentences do not count.
	 *
	 * @param string $text   Text.
	 * @param int    $offset Byte offset.
	 * @param int    $length Byte length.
	 * @return string
	 */
	private static function sentence( $text, $offset, $length ) {
		$before = substr( $text, max( 0, $offset - 160 ), min( 160, $offset ) );
		$cut    = max( strrpos( $before, "\n" ), strrpos( $before, '. ' ), strrpos( $before, '! ' ), strrpos( $before, '? ' ) );
		$start  = false === $cut ? max( 0, $offset - 160 ) : max( 0, $offset - strlen( $before ) + $cut + 1 );
		$after  = substr( $text, $offset + $length, 120 );
		$end    = preg_match( '/[.!?](?:\s|$)|\n/', $after, $m, PREG_OFFSET_CAPTURE ) ? $m[0][1] : strlen( $after );
		return substr( $text, $start, $offset + $length + $end - $start );
	}

	/**
	 * Analyzes content.
	 *
	 * @param array $args {
	 *     Content and review data to analyze.
	 *
	 *     @type string $title    Title.
	 *     @type string $content  HTML content.
	 *     @type int    $modified Last modified time (Unix timestamp).
	 *     @type string $reviewed Last reviewed date (Y-m-d) or empty.
	 *     @type int    $interval Review interval in months, 0 for the default, -1 for evergreen.
	 *     @type int    $now       Current time (Unix timestamp), for tests.
	 *     @type array  $dismissed Ignored findings as "code:value" strings.
	 * }
	 * @return array Score, status, issues, baseline and due timestamps.
	 */
	public static function analyze( array $args ) {
		$args = wp_parse_args(
			$args,
			array(
				'title'     => '',
				'content'   => '',
				'modified'  => 0,
				'reviewed'  => '',
				'interval'  => 0,
				'now'       => time(),
				'dismissed' => array(),
			)
		);

		$now      = (int) $args['now'];
		$year     = (int) wp_date( 'Y', $now );
		$today    = strtotime( wp_date( 'Y-m-d', $now ) . ' 00:00:00 UTC' );
		$issues   = array();
		$title    = trim( html_entity_decode( wp_strip_all_tags( (string) $args['title'] ), ENT_QUOTES, 'UTF-8' ) );
		$text     = self::to_text( $args['content'] );
		$baseline = self::baseline( $args['reviewed'], (int) $args['modified'] );
		$interval = (int) $args['interval'];
		if ( 0 === $interval ) {
			$interval = (int) Fresqora_Settings::get( 'review_months' );
		}

		// Review schedule.
		$due = null;
		if ( $interval > 0 && $baseline ) {
			$due       = strtotime( '+' . $interval . ' months', $baseline );
			$days_left = (int) floor( ( $due - $now ) / DAY_IN_SECONDS );
			if ( $due <= $now ) {
				$issues[] = array(
					'code'  => 'overdue',
					'value' => (int) floor( ( $now - $due ) / DAY_IN_SECONDS ),
				);
			} elseif ( $days_left <= (int) Fresqora_Settings::get( 'soon_days' ) ) {
				$issues[] = array(
					'code'  => 'due_soon',
					'value' => $days_left,
				);
			}
		}

		// Past year in the title.
		if ( '' !== $title && preg_match_all( '/(?<!\d)(20\d\d)(?!\d)/', $title, $years, PREG_OFFSET_CAPTURE ) ) {
			$cues = self::alternation( self::title_cues() );
			foreach ( $years[1] as $match ) {
				$found = (int) $match[0];
				if ( $found >= $year || $found < 2000 ) {
					continue;
				}
				$y      = preg_quote( $match[0], '/' );
				$recent = $found >= $year - 6;
				$bound  = preg_match( '/(?:^|[^\pL])(?:' . $cues . ')(?:[^\pL]|$)[^0-9]{0,40}' . $y . '/iu', $title )
					|| preg_match( '/' . $y . '[^0-9]{0,25}(?:' . $cues . ')(?:[^\pL]|$)/iu', $title )
					|| ( $recent && preg_match( '/[\(\[]\s*' . $y . '\s*[\)\]]/', $title ) )
					|| ( $recent && preg_match( '/' . $y . '\s*[\p{P}\s]*$/u', $title ) );
				if ( $bound ) {
					$issues[] = array(
						'code'    => 'title_year',
						'value'   => $found,
						'snippet' => $title,
					);
					break;
				}
			}
		}

		// Dated phrases such as "as of 2023" or "2024 edition".
		if ( '' !== $text ) {
			$months  = self::alternation( array_keys( self::months() ) );
			$phrases = array(
				'/\bas\s+of\s+(?:(?:' . $months . ')\.?\s+(?:\d{1,2},?\s+)?)?(20\d\d)\b/iu',
				'/\b(?:last\s+)?updated(?:\s+(?:in|for|on))?\s+(?:(?:' . $months . ')\.?\s+(?:\d{1,2},?\s+)?)?(20\d\d)\b/iu',
				'/\b(20\d\d)\s+(?:update|edition|version|guide|review|roundup|round-up|predictions|trends|price list)\b/iu',
				'/\b(?:best|top)\b[^.\n]{0,40}?\b(?:of|in|for)\s+(20\d\d)\b/iu',
				'/\bthis\s+year\s*\(\s*(20\d\d)\s*\)/iu',
				'/\b(?:in|for)\s+(20\d\d)\s+and\s+beyond\b/iu',
			);
			$seen    = array();
			foreach ( $phrases as $regex ) {
				if ( ! preg_match_all( $regex, $text, $m, PREG_OFFSET_CAPTURE | PREG_SET_ORDER ) ) {
					continue;
				}
				foreach ( $m as $hit ) {
					$found = (int) $hit[1][0];
					if ( $found >= $year || isset( $seen[ $hit[0][1] ] ) ) {
						continue;
					}
					$seen[ $hit[0][1] ] = true;
					$issues[]           = array(
						'code'    => 'dated_phrase',
						'value'   => $found,
						'snippet' => self::snippet( $text, $hit[0][1], strlen( $hit[0][0] ) ),
					);
				}
			}

			// Dates in the past that are presented as upcoming or as a deadline.
			foreach ( self::find_dates( $text ) as $date ) {
				if ( $date['end'] >= $today ) {
					continue;
				}
				$window = strtolower( self::sentence( $text, $date['offset'], $date['length'] ) );
				if ( preg_match( '/(?:^|[^\pL])(?:' . self::alternation( self::future_cues() ) . ')(?:[^\pL]|$)/iu', $window ) ) {
					$issues[] = array(
						'code'    => 'expired_date',
						'value'   => $date['label'],
						'snippet' => self::snippet( $text, $date['offset'], $date['length'] ),
					);
				}
			}

			// Time-relative wording, only once the content has aged.
			$relative_after = strtotime( '-' . (int) Fresqora_Settings::get( 'relative_months' ) . ' months', $now );
			if ( $baseline && $baseline < $relative_after && preg_match_all( '/(?:^|[^\pL])(' . self::alternation( self::relative_terms() ) . ')(?=[^\pL]|$)/iu', $text, $m, PREG_OFFSET_CAPTURE ) ) {
				$terms    = array_values( array_unique( array_map( 'strtolower', wp_list_pluck( $m[1], 0 ) ) ) );
				$issues[] = array(
					'code'    => 'relative',
					'value'   => count( $m[1] ),
					'terms'   => array_slice( $terms, 0, 6 ),
					'snippet' => self::snippet( $text, $m[1][0][1], strlen( $m[1][0][0] ) ),
				);
			}
		}

		if ( $args['dismissed'] ) {
			$dismissed = array_flip( (array) $args['dismissed'] );
			$issues    = array_values(
				array_filter(
					$issues,
					function ( $issue ) use ( $dismissed ) {
						return ! isset( $dismissed[ self::signature( $issue ) ] );
					}
				)
			);
		}
		$issues = array_slice( $issues, 0, 30 );
		$score  = self::score( $issues );
		$codes  = wp_list_pluck( $issues, 'code' );
		if ( in_array( 'overdue', $codes, true ) || $score < 60 ) {
			$status = 'stale';
		} elseif ( $issues && ( in_array( 'due_soon', $codes, true ) || $score < 90 ) ) {
			$status = 'soon';
		} else {
			$status = 'fresh';
		}

		return array(
			'score'    => $score,
			'status'   => $status,
			'issues'   => $issues,
			'baseline' => $baseline,
			'due'      => $due,
		);
	}

	/**
	 * Stable key for a finding, used to ignore it.
	 *
	 * @param array $issue Issue.
	 * @return string
	 */
	public static function signature( array $issue ) {
		return $issue['code'] . ':' . ( is_scalar( $issue['value'] ) ? $issue['value'] : '' );
	}

	/**
	 * Whether a finding can be ignored. Schedule findings cannot.
	 *
	 * @param array $issue Issue.
	 * @return bool
	 */
	public static function can_dismiss( array $issue ) {
		return ! in_array( $issue['code'], array( 'overdue', 'due_soon' ), true );
	}

	/**
	 * The point from which the review clock runs: the review date, else the last modification.
	 *
	 * @param string $reviewed Review date (Y-m-d).
	 * @param int    $modified Modified timestamp.
	 * @return int
	 */
	public static function baseline( $reviewed, $modified ) {
		$reviewed_ts = ( is_string( $reviewed ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $reviewed ) ) ? strtotime( $reviewed . ' 12:00:00 UTC' ) : 0;
		return max( (int) $reviewed_ts, (int) $modified );
	}

	/**
	 * Score from 100 down, with a cap per issue type so one kind of problem does not dominate.
	 *
	 * @param array $issues Issues.
	 * @return int
	 */
	public static function score( array $issues ) {
		$weights = self::weights();
		$caps    = array(
			'dated_phrase' => 30,
			'expired_date' => 40,
			'relative'     => 15,
		);
		$totals  = array();
		foreach ( $issues as $issue ) {
			$code = $issue['code'];
			if ( ! isset( $weights[ $code ] ) ) {
				continue;
			}
			$points = 'relative' === $code ? $weights[ $code ] * max( 1, (int) $issue['value'] ) : $weights[ $code ];
			if ( 'overdue' === $code ) {
				$points += min( 20, (int) floor( (int) $issue['value'] / 30 ) * 2 );
			}
			$totals[ $code ] = ( isset( $totals[ $code ] ) ? $totals[ $code ] : 0 ) + $points;
			if ( isset( $caps[ $code ] ) ) {
				$totals[ $code ] = min( $caps[ $code ], $totals[ $code ] );
			}
		}
		return max( 0, 100 - (int) array_sum( $totals ) );
	}

	/**
	 * Finds full dates and month-year dates in text.
	 *
	 * @param string $text Text.
	 * @return array[] Each with offset, length, label and end timestamp.
	 */
	public static function find_dates( $text ) {
		$months = self::months();
		$alt    = self::alternation( array_keys( $months ) );
		$found  = array();
		$taken  = array();
		$add    = function ( $offset, $length, $y, $mon, $day ) use ( &$found, &$taken ) {
			for ( $i = $offset; $i < $offset + $length; $i++ ) {
				if ( isset( $taken[ $i ] ) ) {
					return;
				}
			}
			if ( $day && ! checkdate( $mon, $day, $y ) ) {
				return;
			}
			$end = $day ? gmmktime( 23, 59, 59, $mon, $day, $y ) : gmmktime( 23, 59, 59, $mon + 1, 0, $y );
			for ( $i = $offset; $i < $offset + $length; $i++ ) {
				$taken[ $i ] = true;
			}
			$found[] = array(
				'offset' => $offset,
				'length' => $length,
				'label'  => $day ? gmdate( 'Y-m-d', $end ) : gmdate( 'Y-m', $end ),
				'end'    => $end,
			);
		};
		$lower  = function ( $s ) {
			return function_exists( 'mb_strtolower' ) ? mb_strtolower( $s ) : strtolower( $s );
		};

		if ( preg_match_all( '/\b(' . $alt . ')\.?\s+(\d{1,2})(?:st|nd|rd|th)?,?\s+(20\d\d)\b/iu', $text, $m, PREG_OFFSET_CAPTURE | PREG_SET_ORDER ) ) {
			foreach ( $m as $hit ) {
				$add( $hit[0][1], strlen( $hit[0][0] ), (int) $hit[3][0], $months[ $lower( $hit[1][0] ) ], (int) $hit[2][0] );
			}
		}
		if ( preg_match_all( '/\b(\d{1,2})(?:st|nd|rd|th)?\.?\s+(' . $alt . ')\.?,?\s+(20\d\d)\b/iu', $text, $m, PREG_OFFSET_CAPTURE | PREG_SET_ORDER ) ) {
			foreach ( $m as $hit ) {
				$add( $hit[0][1], strlen( $hit[0][0] ), (int) $hit[3][0], $months[ $lower( $hit[2][0] ) ], (int) $hit[1][0] );
			}
		}
		if ( preg_match_all( '/(?<![\d-])(20\d\d)-(\d{2})-(\d{2})(?![\d-])/', $text, $m, PREG_OFFSET_CAPTURE | PREG_SET_ORDER ) ) {
			foreach ( $m as $hit ) {
				$add( $hit[0][1], strlen( $hit[0][0] ), (int) $hit[1][0], (int) $hit[2][0], (int) $hit[3][0] );
			}
		}
		if ( preg_match_all( '/\b(' . $alt . ')\.?\s+(20\d\d)\b/iu', $text, $m, PREG_OFFSET_CAPTURE | PREG_SET_ORDER ) ) {
			foreach ( $m as $hit ) {
				$add( $hit[0][1], strlen( $hit[0][0] ), (int) $hit[2][0], $months[ $lower( $hit[1][0] ) ], 0 );
			}
		}

		usort(
			$found,
			function ( $a, $b ) {
				return $a['offset'] - $b['offset'];
			}
		);
		return array_slice( $found, 0, 50 );
	}

	/**
	 * Human readable message for an issue.
	 *
	 * @param array $issue Issue.
	 * @return string
	 */
	public static function message( array $issue ) {
		$value = isset( $issue['value'] ) ? $issue['value'] : '';
		switch ( $issue['code'] ) {
			case 'overdue':
				/* translators: %s: number of days. */
				return sprintf( _n( 'Review is %s day overdue.', 'Review is %s days overdue.', (int) $value, 'fresqora' ), number_format_i18n( (int) $value ) );
			case 'due_soon':
				/* translators: %s: number of days. */
				return 0 === (int) $value ? __( 'Review is due today.', 'fresqora' ) : sprintf( _n( 'Review is due in %s day.', 'Review is due in %s days.', (int) $value, 'fresqora' ), number_format_i18n( (int) $value ) );
			case 'title_year':
				/* translators: %d: year. */
				return sprintf( __( 'The title mentions %d.', 'fresqora' ), (int) $value );
			case 'dated_phrase':
				/* translators: %d: year. */
				return sprintf( __( 'The text says the information is from %d.', 'fresqora' ), (int) $value );
			case 'expired_date':
				/* translators: %s: date. */
				return sprintf( __( 'Upcoming date or deadline that has passed: %s.', 'fresqora' ), self::format_label( (string) $value ) );
			case 'relative':
				/* translators: 1: number of phrases, 2: list of phrases. */
				return sprintf( _n( '%1$s time-relative phrase: %2$s.', '%1$s time-relative phrases: %2$s.', (int) $value, 'fresqora' ), number_format_i18n( (int) $value ), implode( ', ', isset( $issue['terms'] ) ? (array) $issue['terms'] : array() ) );
		}
		return '';
	}

	/**
	 * Formats a stored date label in the site's date format.
	 *
	 * @param string $label Y-m-d or Y-m.
	 * @return string
	 */
	public static function format_label( $label ) {
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $label ) ) {
			return wp_date( get_option( 'date_format' ), strtotime( $label . ' 12:00:00 UTC' ), new DateTimeZone( 'UTC' ) );
		}
		if ( preg_match( '/^\d{4}-\d{2}$/', $label ) ) {
			return wp_date( 'F Y', strtotime( $label . '-01 12:00:00 UTC' ), new DateTimeZone( 'UTC' ) );
		}
		return $label;
	}
}

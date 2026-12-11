<?php
/**
 * Plugin Name: UA YouTube Channel
 * Update URI: https://github.com/portallcomua/UA-YouTube-Channel
 * Description: Відображає та синхронізує відео з YouTube-каналу, публічних плейлистів (включно з каналами без власних завантажень), RSS-потоків і відкритих джерел екранізацій відомих книг українською мовою.
 * Version: 2.0.0
 * Author: UAServer (Enhanced)
 * Author URI: https://uaserver.pp.ua/
 * Text Domain: ua-youtube-channel
 * Domain Path: /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class UA_YouTube_Channel {
	const VERSION       = '2.0.0';
	const OPTION        = 'uaytc_settings';
	const CACHE         = 'uaytc_videos_v2';
	const CACHE_CATALOG = 'uaytc_adaptations_catalog_v2';

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'admin_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_shortcode( 'ua_youtube_channel', array( $this, 'shortcode' ) );
		add_shortcode( 'ua_book_adaptations', array( $this, 'adaptations_shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
		add_action( 'admin_post_uaytc_refresh', array( $this, 'refresh_cache' ) );
	}

	public static function defaults() {
		return array(
			'channel_url'            => 'https://www.youtube.com/@bookmarketppua',
			'api_key'                => '',
			'extra_sources'          => 'PLZVdPTFf0lzo',
			'layout'                 => 'grid',
			'columns'                => 3,
			'per_page'               => 12,
			'show_date'              => 1,
			'show_description'       => 1,
			'description_words'      => 35,
			'cache_hours'            => 6,
			'playlist_fallback'      => 1,
			'rss_fallback'           => 1,
			'enable_yt_search'       => 1,
			'search_queries'         => 'екранізація книги фільм українською
український фільм за мотивами твору',
			'exclude_keywords'       => 'трейлер,тізер,teaser,trailer,огляд,реакція,shorts,#shorts',
			'enable_wikidata'        => 1,
			'show_filter_bar'        => 1,
		);
	}

	public function settings() {
		return wp_parse_args( get_option( self::OPTION, array() ), self::defaults() );
	}

	public function admin_menu() {
		add_options_page(
			__( 'UA YouTube Channel', 'ua-youtube-channel' ),
			__( 'UA YouTube Channel', 'ua-youtube-channel' ),
			'manage_options',
			'ua-youtube-channel',
			array( $this, 'settings_page' )
		);
	}

	public function register_settings() {
		register_setting( 'uaytc_settings_group', self::OPTION, array( $this, 'sanitize_settings' ) );
	}

	public function sanitize_settings( $input ) {
		$defaults = self::defaults();
		$out      = array();

		$raw_url = isset( $input['channel_url'] ) ? trim( wp_unslash( $input['channel_url'] ) ) : '';
		// Прибираємо випадкові не-ASCII символи наприкінці URL (наприклад @bookmarketppuaі).
		$raw_url = preg_replace( '/[^\x21-\x7E]+$/u', '', $raw_url );
		$url     = $raw_url ? trim( esc_url_raw( $raw_url ) ) : '';
		if ( $url && ! preg_match( '~^https?://(www\.|m\.)?youtube\.com/~i', $url ) ) {
			add_settings_error( self::OPTION, 'invalid_channel', __( 'Вкажіть посилання саме на YouTube-канал або плейлист.', 'ua-youtube-channel' ) );
			$url = '';
		}

		$out['channel_url']       = $url;
		$out['api_key']           = isset( $input['api_key'] ) ? sanitize_text_field( wp_unslash( $input['api_key'] ) ) : '';
		$out['extra_sources']     = isset( $input['extra_sources'] ) ? sanitize_textarea_field( wp_unslash( $input['extra_sources'] ) ) : '';
		$out['layout']            = ( isset( $input['layout'] ) && 'row' === $input['layout'] ) ? 'row' : 'grid';
		$out['columns']           = isset( $input['columns'] ) ? max( 1, min( 6, absint( $input['columns'] ) ) ) : $defaults['columns'];
		$out['per_page']          = isset( $input['per_page'] ) ? max( 1, min( 100, absint( $input['per_page'] ) ) ) : $defaults['per_page'];
		$out['show_date']         = empty( $input['show_date'] ) ? 0 : 1;
		$out['show_description']  = empty( $input['show_description'] ) ? 0 : 1;
		$out['description_words'] = isset( $input['description_words'] ) ? max( 5, min( 150, absint( $input['description_words'] ) ) ) : $defaults['description_words'];
		$out['cache_hours']       = isset( $input['cache_hours'] ) ? max( 1, min( 48, absint( $input['cache_hours'] ) ) ) : $defaults['cache_hours'];
		$out['playlist_fallback'] = empty( $input['playlist_fallback'] ) ? 0 : 1;
		$out['rss_fallback']      = empty( $input['rss_fallback'] ) ? 0 : 1;
		$out['enable_yt_search']  = empty( $input['enable_yt_search'] ) ? 0 : 1;
		$out['search_queries']    = isset( $input['search_queries'] ) ? sanitize_textarea_field( wp_unslash( $input['search_queries'] ) ) : '';
		$out['exclude_keywords']  = isset( $input['exclude_keywords'] ) ? sanitize_text_field( wp_unslash( $input['exclude_keywords'] ) ) : '';
		$out['enable_wikidata']   = empty( $input['enable_wikidata'] ) ? 0 : 1;
		$out['show_filter_bar']   = empty( $input['show_filter_bar'] ) ? 0 : 1;

		delete_transient( self::CACHE );
		delete_transient( self::CACHE_CATALOG );
		return $out;
	}

	public function settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s           = $this->settings();
		$refresh_url = wp_nonce_url( admin_url( 'admin-post.php?action=uaytc_refresh' ), 'uaytc_refresh' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'UA YouTube Channel (v2.0 — Плейлисти та Екранізації)', 'ua-youtube-channel' ); ?></h1>
			<p><?php esc_html_e( 'Синхронізує відео з YouTube-каналу, його публічних плейлистів (якщо власних відео ще немає), RSS-стрічок без витрати квот, а також із зовнішніх джерел екранізацій відомих книг українською.', 'ua-youtube-channel' ); ?></p>

			<form method="post" action="options.php">
				<?php settings_fields( 'uaytc_settings_group' ); ?>
				<h2><?php esc_html_e( 'Основний YouTube-канал і ключ API', 'ua-youtube-channel' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="uaytc_channel_url"><?php esc_html_e( 'Посилання на канал або плейлист', 'ua-youtube-channel' ); ?></label></th>
						<td>
							<input id="uaytc_channel_url" class="regular-text" type="url" name="<?php echo esc_attr( self::OPTION ); ?>[channel_url]" value="<?php echo esc_attr( $s['channel_url'] ); ?>" placeholder="https://www.youtube.com/@bookmarketppua" required>
							<p class="description"><?php esc_html_e( 'Підтримуються посилання @handle, /channel/UC... та /playlist?list=PL...', 'ua-youtube-channel' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="uaytc_api_key"><?php esc_html_e( 'YouTube API Key', 'ua-youtube-channel' ); ?></label></th>
						<td>
							<input id="uaytc_api_key" class="regular-text" type="password" autocomplete="new-password" name="<?php echo esc_attr( self::OPTION ); ?>[api_key]" value="<?php echo esc_attr( $s['api_key'] ); ?>">
							<p class="description"><?php esc_html_e( 'Необов\'язково, якщо увімкнений RSS-резерв (до 15 відео з кожного плейлиста). Для повного архіву до 500 відео вкажіть ключ YouTube Data API v3.', 'ua-youtube-channel' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Автоматичний захист від помилки playlistNotFound', 'ua-youtube-channel' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[playlist_fallback]" value="1" <?php checked( $s['playlist_fallback'] ); ?>> <?php esc_html_e( 'Якщо у каналу 0 власних завантажень (UU... не існує), автоматично підтягувати відео з публічних плейлистів каналу', 'ua-youtube-channel' ); ?></label><br>
							<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[rss_fallback]" value="1" <?php checked( $s['rss_fallback'] ); ?>> <?php esc_html_e( 'Резервний режим через YouTube Atom RSS (працює без API Key і при вичерпанні квоти)', 'ua-youtube-channel' ); ?></label>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Зовнішні джерела: екранізації відомих книг українською', 'ua-youtube-channel' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="uaytc_extra_sources"><?php esc_html_e( 'Додаткові плейлисти або канали', 'ua-youtube-channel' ); ?></label></th>
						<td>
							<textarea id="uaytc_extra_sources" class="large-text code" rows="3" name="<?php echo esc_attr( self::OPTION ); ?>[extra_sources]" placeholder="PLZVdPTFf0lzo"><?php echo esc_textarea( $s['extra_sources'] ); ?></textarea>
							<p class="description"><?php esc_html_e( 'Вкажіть ID плейлистів (PL...), ID каналів (UC...) або повні посилання з нового рядка. Працює навіть без API-ключа через RSS.', 'ua-youtube-channel' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Автопошук на YouTube (через API Key)', 'ua-youtube-channel' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[enable_yt_search]" value="1" <?php checked( $s['enable_yt_search'] ); ?>> <?php esc_html_e( 'Підтягувати повнометражні фільми-екранізації українською мовою (search.list, relevanceLanguage=uk)', 'ua-youtube-channel' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="uaytc_search_queries"><?php esc_html_e( 'Пошукові запити для екранізацій', 'ua-youtube-channel' ); ?></label></th>
						<td>
							<textarea id="uaytc_search_queries" class="large-text" rows="3" name="<?php echo esc_attr( self::OPTION ); ?>[search_queries]"><?php echo esc_textarea( $s['search_queries'] ); ?></textarea>
							<p class="description"><?php esc_html_e( 'По одному запиту на рядок. Довжина відео фільтрується (medium/long), щоб відсіювати короткі ролики.', 'ua-youtube-channel' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="uaytc_exclude_keywords"><?php esc_html_e( 'Стоп-слова (відсіювати трейлери/огляди)', 'ua-youtube-channel' ); ?></label></th>
						<td><input id="uaytc_exclude_keywords" class="regular-text" type="text" name="<?php echo esc_attr( self::OPTION ); ?>[exclude_keywords]" value="<?php echo esc_attr( $s['exclude_keywords'] ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Каталог Вікіданих (без API Key)', 'ua-youtube-channel' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[enable_wikidata]" value="1" <?php checked( $s['enable_wikidata'] ); ?>> <?php esc_html_e( 'Підтягувати структурований каталог українських екранізацій із Wikidata (фільм + книга + автор + YouTube-відео)', 'ua-youtube-channel' ); ?></label></td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Вигляд на сторінці', 'ua-youtube-channel' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Режим виводу', 'ua-youtube-channel' ); ?></th>
						<td>
							<select name="<?php echo esc_attr( self::OPTION ); ?>[layout]">
								<option value="grid" <?php selected( $s['layout'], 'grid' ); ?>><?php esc_html_e( 'Колонки (сітка)', 'ua-youtube-channel' ); ?></option>
								<option value="row" <?php selected( $s['layout'], 'row' ); ?>><?php esc_html_e( 'Один горизонтальний рядок', 'ua-youtube-channel' ); ?></option>
							</select>
						</td>
					</tr>
					<tr><th scope="row"><label for="uaytc_columns"><?php esc_html_e( 'Кількість колонок', 'ua-youtube-channel' ); ?></label></th><td><input id="uaytc_columns" type="number" min="1" max="6" name="<?php echo esc_attr( self::OPTION ); ?>[columns]" value="<?php echo esc_attr( $s['columns'] ); ?>"></td></tr>
					<tr><th scope="row"><label for="uaytc_per_page"><?php esc_html_e( 'Відео на сторінці', 'ua-youtube-channel' ); ?></label></th><td><input id="uaytc_per_page" type="number" min="1" max="100" name="<?php echo esc_attr( self::OPTION ); ?>[per_page]" value="<?php echo esc_attr( $s['per_page'] ); ?>"></td></tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Елементи картки', 'ua-youtube-channel' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[show_date]" value="1" <?php checked( $s['show_date'] ); ?>> <?php esc_html_e( 'Показувати дату публікації', 'ua-youtube-channel' ); ?></label><br>
							<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[show_description]" value="1" <?php checked( $s['show_description'] ); ?>> <?php esc_html_e( 'Показувати опис під відео', 'ua-youtube-channel' ); ?></label><br>
							<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[show_filter_bar]" value="1" <?php checked( $s['show_filter_bar'] ); ?>> <?php esc_html_e( 'Показувати панель пошуку та фільтрів на сайті', 'ua-youtube-channel' ); ?></label>
						</td>
					</tr>
					<tr><th scope="row"><label for="uaytc_description_words"><?php esc_html_e( 'Довжина опису (слів)', 'ua-youtube-channel' ); ?></label></th><td><input id="uaytc_description_words" type="number" min="5" max="150" name="<?php echo esc_attr( self::OPTION ); ?>[description_words]" value="<?php echo esc_attr( $s['description_words'] ); ?>"></td></tr>
					<tr><th scope="row"><label for="uaytc_cache_hours"><?php esc_html_e( 'Оновлювати список кожні (годин)', 'ua-youtube-channel' ); ?></label></th><td><input id="uaytc_cache_hours" type="number" min="1" max="48" name="<?php echo esc_attr( self::OPTION ); ?>[cache_hours]" value="<?php echo esc_attr( $s['cache_hours'] ); ?>"></td></tr>
				</table>
				<?php submit_button( __( 'Зберегти налаштування', 'ua-youtube-channel' ) ); ?>
			</form>

			<hr>
			<h2><?php esc_html_e( 'Шорткоди та діагностика', 'ua-youtube-channel' ); ?></h2>
			<p><code>[ua_youtube_channel]</code> — <?php esc_html_e( 'основна вітрина (канал + плейлисти + зовнішні YouTube-екранізації).', 'ua-youtube-channel' ); ?></p>
			<p><code>[ua_book_adaptations]</code> — <?php esc_html_e( 'каталог екранізацій відомих книг українською з Wikidata (книга, автор, рік, YouTube).', 'ua-youtube-channel' ); ?></p>
			<p><a class="button button-secondary" href="<?php echo esc_url( $refresh_url ); ?>"><?php esc_html_e( 'Оновити кеш відео зараз', 'ua-youtube-channel' ); ?></a></p>
		</div>
		<?php
	}

	public function refresh_cache() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Недостатньо прав.', 'ua-youtube-channel' ) );
		}
		check_admin_referer( 'uaytc_refresh' );
		delete_transient( self::CACHE );
		delete_transient( self::CACHE_CATALOG );
		$this->get_videos( true );
		$this->get_adaptations_catalog( true );
		wp_safe_redirect( add_query_arg( array( 'page' => 'ua-youtube-channel', 'uaytc_refreshed' => '1' ), admin_url( 'options-general.php' ) ) );
		exit;
	}

	private function api_get( $endpoint, $params, $api_key ) {
		$params['key'] = $api_key;
		$url           = add_query_arg( $params, 'https://www.googleapis.com/youtube/v3/' . $endpoint );
		$response      = wp_remote_get( $url, array( 'timeout' => 25 ) );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $code || ! is_array( $data ) ) {
			$message = isset( $data['error']['message'] ) ? $data['error']['message'] : __( 'YouTube API повернув помилку.', 'ua-youtube-channel' );
			$reason  = isset( $data['error']['errors'][0]['reason'] ) ? $data['error']['errors'][0]['reason'] : '';
			if ( $reason ) {
				$message .= ' [' . sanitize_text_field( $reason ) . ']';
			}
			return new WP_Error( 'uaytc_api_error', $message, array( 'reason' => $reason ) );
		}
		return $data;
	}

	private function extract_playlist_id( $url ) {
		if ( preg_match( '~[?&]list=([a-zA-Z0-9_-]{10,})~', $url, $m ) ) {
			return $m[1];
		}
		if ( preg_match( '~^(PL|UU|FL|OL)[a-zA-Z0-9_-]{8,}$~', trim( $url ), $m ) ) {
			return trim( $url );
		}
		return '';
	}

	private function get_channel_id( $url, $api_key ) {
		$url    = preg_replace( '/[^\x21-\x7E]+$/u', '', trim( $url ) );
		$params = array( 'part' => 'id' );
		if ( preg_match( '~youtube\.com/channel/(UC[a-zA-Z0-9_-]{20,})~', $url, $m ) ) {
			$params['id'] = $m[1];
		} elseif ( preg_match( '~^(UC[a-zA-Z0-9_-]{20,})$~', $url, $m ) ) {
			$params['id'] = $m[1];
		} elseif ( preg_match( '~youtube\.com/@([a-zA-Z0-9._-]+)~', $url, $m ) ) {
			$params['forHandle'] = $m[1];
		} elseif ( preg_match( '~youtube\.com/user/([a-zA-Z0-9._-]+)~', $url, $m ) ) {
			$params['forUsername'] = $m[1];
		} else {
			return new WP_Error( 'uaytc_bad_url', __( 'Підтримуються посилання youtube.com/@handle, /channel/ID та /playlist?list=ID.', 'ua-youtube-channel' ) );
		}
		$data = $this->api_get( 'channels', $params, $api_key );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		if ( empty( $data['items'][0]['id'] ) ) {
			return new WP_Error( 'uaytc_channel_not_found', __( 'YouTube-канал не знайдено. Перевірте посилання.', 'ua-youtube-channel' ) );
		}
		return $data['items'][0]['id'];
	}

	private function resolve_channel_id_without_api( $url ) {
		$url = preg_replace( '/[^\x21-\x7E]+$/u', '', trim( $url ) );
		if ( preg_match( '~youtube\.com/channel/(UC[a-zA-Z0-9_-]{20,})~', $url, $m ) ) {
			return $m[1];
		}
		if ( preg_match( '~^(UC[a-zA-Z0-9_-]{20,})$~', $url, $m ) ) {
			return $m[1];
		}
		$response = wp_remote_get( $url, array( 'timeout' => 15, 'user-agent' => 'Mozilla/5.0' ) );
		if ( is_wp_error( $response ) ) {
			return '';
		}
		$body = wp_remote_retrieve_body( $response );
		if ( preg_match( '~"externalId":"(UC[a-zA-Z0-9_-]{20,})"~', $body, $m ) ) {
			return $m[1];
		}
		if ( preg_match( '~"channelId":"(UC[a-zA-Z0-9_-]{20,})"~', $body, $m ) ) {
			return $m[1];
		}
		return '';
	}

	private function discover_playlists_from_html( $url ) {
		$url       = preg_replace( '/[^\x21-\x7E]+$/u', '', trim( $url ) );
		$playlists = array();
		$target    = rtrim( $url, '/' ) . '/playlists';
		$response  = wp_remote_get( $target, array( 'timeout' => 15, 'user-agent' => 'Mozilla/5.0' ) );
		if ( is_wp_error( $response ) ) {
			return $playlists;
		}
		$body = wp_remote_retrieve_body( $response );
		if ( preg_match_all( '~"playlistId":"(PL[a-zA-Z0-9_-]{8,})"~', $body, $matches ) ) {
			$playlists = array_values( array_unique( $matches[1] ) );
		}
		return $playlists;
	}

	private function fetch_rss_feed( $feed_url, $source_label = 'YouTube RSS' ) {
		$response = wp_remote_get( $feed_url, array( 'timeout' => 20 ) );
		if ( is_wp_error( $response ) ) {
			return array();
		}
		if ( 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return array();
		}
		$xml_body = wp_remote_retrieve_body( $response );
		if ( ! $xml_body || false === strpos( $xml_body, '<entry>' ) ) {
			return array();
		}
		$prev = libxml_use_internal_errors( true );
		$xml  = simplexml_load_string( $xml_body );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );
		if ( ! $xml ) {
			return array();
		}

		$videos = array();
		foreach ( $xml->entry as $entry ) {
			$yt    = $entry->children( 'http://www.youtube.com/xml/schemas/2015' );
			$media = $entry->children( 'http://search.yahoo.com/mrss/' );
			$id    = isset( $yt->videoId ) ? sanitize_text_field( (string) $yt->videoId ) : '';
			if ( ! $id ) {
				continue;
			}
			$title       = sanitize_text_field( (string) $entry->title );
			$description = '';
			$thumb       = 'https://i.ytimg.com/vi/' . $id . '/hqdefault.jpg';
			if ( isset( $media->group ) ) {
				if ( isset( $media->group->description ) ) {
					$description = sanitize_textarea_field( (string) $media->group->description );
				}
				if ( isset( $media->group->thumbnail ) ) {
					$attrs = $media->group->thumbnail->attributes();
					if ( ! empty( $attrs['url'] ) ) {
						$thumb = esc_url_raw( (string) $attrs['url'] );
					}
				}
			}
			$videos[] = array(
				'id'          => $id,
				'title'       => $title,
				'url'         => 'https://www.youtube.com/watch?v=' . rawurlencode( $id ),
				'thumbnail'   => $thumb,
				'description' => $description,
				'date'        => isset( $entry->published ) ? substr( (string) $entry->published, 0, 10 ) : '',
				'source'      => $source_label,
			);
		}
		return $videos;
	}

	private function fetch_playlist_items_api( $playlist_id, $api_key, $source_label = 'Плейлист YouTube' ) {
		$videos     = array();
		$page_token = '';
		$pages      = 0;
		do {
			$params = array(
				'part'       => 'snippet,contentDetails',
				'playlistId' => $playlist_id,
				'maxResults' => 50,
			);
			if ( $page_token ) {
				$params['pageToken'] = $page_token;
			}
			$data = $this->api_get( 'playlistItems', $params, $api_key );
			if ( is_wp_error( $data ) ) {
				return $data;
			}
			foreach ( (array) $data['items'] as $item ) {
				$snippet = isset( $item['snippet'] ) ? $item['snippet'] : array();
				$id      = isset( $item['contentDetails']['videoId'] ) ? $item['contentDetails']['videoId'] : '';
				if ( ! $id || empty( $snippet['title'] ) || 'Private video' === $snippet['title'] || 'Deleted video' === $snippet['title'] ) {
					continue;
				}
				$thumbs = isset( $snippet['thumbnails'] ) ? $snippet['thumbnails'] : array();
				$thumb  = isset( $thumbs['high']['url'] ) ? $thumbs['high']['url'] : ( isset( $thumbs['medium']['url'] ) ? $thumbs['medium']['url'] : 'https://i.ytimg.com/vi/' . $id . '/hqdefault.jpg' );
				$videos[] = array(
					'id'          => sanitize_text_field( $id ),
					'title'       => sanitize_text_field( $snippet['title'] ),
					'url'         => 'https://www.youtube.com/watch?v=' . rawurlencode( $id ),
					'thumbnail'   => esc_url_raw( $thumb ),
					'description' => isset( $snippet['description'] ) ? sanitize_textarea_field( $snippet['description'] ) : '',
					'date'        => isset( $snippet['publishedAt'] ) ? substr( $snippet['publishedAt'], 0, 10 ) : '',
					'source'      => $source_label,
				);
				if ( count( $videos ) >= 500 ) {
					break;
				}
			}
			$page_token = isset( $data['nextPageToken'] ) ? $data['nextPageToken'] : '';
			$pages++;
		} while ( $page_token && $pages < 10 && count( $videos ) < 500 );
		return $videos;
	}

	private function fetch_youtube_search_adaptations( $api_key, $queries_raw, $exclude_raw ) {
		$queries  = array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) $queries_raw ) ) );
		$excludes = array_filter( array_map( 'mb_strtolower', array_map( 'trim', explode( ',', (string) $exclude_raw ) ) ) );
		$videos   = array();

		foreach ( array_slice( $queries, 0, 3 ) as $query ) {
			foreach ( array( 'long', 'medium' ) as $duration ) {
				$data = $this->api_get(
					'search',
					array(
						'part'              => 'snippet',
						'type'              => 'video',
						'q'                 => $query,
						'relevanceLanguage' => 'uk',
						'videoDuration'     => $duration,
						'videoEmbeddable'   => 'true',
						'maxResults'        => 15,
					),
					$api_key
				);
				if ( is_wp_error( $data ) || empty( $data['items'] ) ) {
					continue;
				}
				foreach ( $data['items'] as $item ) {
					$id      = isset( $item['id']['videoId'] ) ? $item['id']['videoId'] : '';
					$snippet = isset( $item['snippet'] ) ? $item['snippet'] : array();
					if ( ! $id || empty( $snippet['title'] ) ) {
						continue;
					}
					$haystack = mb_strtolower( $snippet['title'] . ' ' . ( isset( $snippet['description'] ) ? $snippet['description'] : '' ) );
					$skip     = false;
					foreach ( $excludes as $bad ) {
						if ( $bad && false !== mb_strpos( $haystack, $bad ) ) {
							$skip = true;
							break;
						}
					}
					if ( $skip ) {
						continue;
					}
					$thumbs   = isset( $snippet['thumbnails'] ) ? $snippet['thumbnails'] : array();
					$thumb    = isset( $thumbs['high']['url'] ) ? $thumbs['high']['url'] : 'https://i.ytimg.com/vi/' . $id . '/hqdefault.jpg';
					$videos[] = array(
						'id'          => sanitize_text_field( $id ),
						'title'       => sanitize_text_field( html_entity_decode( $snippet['title'], ENT_QUOTES, 'UTF-8' ) ),
						'url'         => 'https://www.youtube.com/watch?v=' . rawurlencode( $id ),
						'thumbnail'   => esc_url_raw( $thumb ),
						'description' => isset( $snippet['description'] ) ? sanitize_textarea_field( $snippet['description'] ) : '',
						'date'        => isset( $snippet['publishedAt'] ) ? substr( $snippet['publishedAt'], 0, 10 ) : '',
						'source'      => __( 'Пошук екранізацій (YouTube)', 'ua-youtube-channel' ),
					);
				}
			}
		}
		return $videos;
	}

	private function get_videos( $force = false ) {
		$cached = get_transient( self::CACHE );
		if ( ! $force && is_array( $cached ) ) {
			return $cached;
		}
		$s      = $this->settings();
		$videos = array();
		$seen   = array();

		$push_videos = function( $items ) use ( &$videos, &$seen ) {
			foreach ( (array) $items as $v ) {
				if ( empty( $v['id'] ) || isset( $seen[ $v['id'] ] ) ) {
					continue;
				}
				$seen[ $v['id'] ] = true;
				$videos[]         = $v;
			}
		};

		// 1. Основне джерело: прямий плейлист або канал (@handle / UC...).
		if ( ! empty( $s['channel_url'] ) ) {
			$direct_playlist = $this->extract_playlist_id( $s['channel_url'] );
			if ( $direct_playlist ) {
				if ( ! empty( $s['api_key'] ) ) {
					$res = $this->fetch_playlist_items_api( $direct_playlist, $s['api_key'], __( 'Плейлист каналу', 'ua-youtube-channel' ) );
					if ( ! is_wp_error( $res ) ) {
						$push_videos( $res );
					}
				}
				if ( empty( $videos ) && ! empty( $s['rss_fallback'] ) ) {
					$push_videos( $this->fetch_rss_feed( 'https://www.youtube.com/feeds/videos.xml?playlist_id=' . rawurlencode( $direct_playlist ), __( 'Плейлист (RSS)', 'ua-youtube-channel' ) ) );
				}
			} elseif ( ! empty( $s['api_key'] ) ) {
				$channel_id = $this->get_channel_id( $s['channel_url'], $s['api_key'] );
				if ( ! is_wp_error( $channel_id ) ) {
					$channel = $this->api_get( 'channels', array( 'part' => 'contentDetails', 'id' => $channel_id ), $s['api_key'] );
					$uploads = isset( $channel['items'][0]['contentDetails']['relatedPlaylists']['uploads'] ) ? $channel['items'][0]['contentDetails']['relatedPlaylists']['uploads'] : '';
					$loaded_uploads = false;

					if ( $uploads ) {
						$res = $this->fetch_playlist_items_api( $uploads, $s['api_key'], __( 'Відео каналу', 'ua-youtube-channel' ) );
						if ( ! is_wp_error( $res ) && ! empty( $res ) ) {
							$push_videos( $res );
							$loaded_uploads = true;
						}
					}

					// Виправлення playlistNotFound: якщо канал не має власних завантажень (UU... відсутній або порожній),
					// завантажуємо відео з публічних плейлистів цього каналу (наприклад PLZVdPTFf0lzo).
					if ( ! $loaded_uploads && ! empty( $s['playlist_fallback'] ) ) {
						$playlists = $this->api_get(
							'playlists',
							array( 'part' => 'snippet,contentDetails', 'channelId' => $channel_id, 'maxResults' => 25 ),
							$s['api_key']
						);
						if ( ! is_wp_error( $playlists ) && ! empty( $playlists['items'] ) ) {
							foreach ( $playlists['items'] as $pl ) {
								$pl_id    = isset( $pl['id'] ) ? $pl['id'] : '';
								$pl_title = isset( $pl['snippet']['title'] ) ? $pl['snippet']['title'] : __( 'Плейлист каналу', 'ua-youtube-channel' );
								if ( $pl_id ) {
									$pl_items = $this->fetch_playlist_items_api( $pl_id, $s['api_key'], $pl_title );
									if ( ! is_wp_error( $pl_items ) ) {
										$push_videos( $pl_items );
									}
								}
							}
						}
					}
				}
			}

			// RSS-резерв, якщо API Key порожній або квота вичерпана / не повернула відео.
			if ( empty( $videos ) && ! empty( $s['rss_fallback'] ) ) {
				$cid = $this->resolve_channel_id_without_api( $s['channel_url'] );
				if ( $cid ) {
					$push_videos( $this->fetch_rss_feed( 'https://www.youtube.com/feeds/videos.xml?channel_id=' . rawurlencode( $cid ), __( 'Канал (RSS)', 'ua-youtube-channel' ) ) );
				}
				if ( empty( $videos ) && ! empty( $s['playlist_fallback'] ) ) {
					foreach ( $this->discover_playlists_from_html( $s['channel_url'] ) as $pl_id ) {
						$push_videos( $this->fetch_rss_feed( 'https://www.youtube.com/feeds/videos.xml?playlist_id=' . rawurlencode( $pl_id ), __( 'Плейлист каналу (RSS)', 'ua-youtube-channel' ) ) );
					}
				}
			}
		}

		// 2. Додаткові зовнішні плейлисти або канали (через кому або з нового рядка).
		if ( ! empty( $s['extra_sources'] ) ) {
			$lines = array_filter( array_map( 'trim', preg_split( '/[\r\n,]+/', (string) $s['extra_sources'] ) ) );
			foreach ( $lines as $src ) {
				$pl_id = $this->extract_playlist_id( $src );
				if ( $pl_id ) {
					$loaded = false;
					if ( ! empty( $s['api_key'] ) ) {
						$res = $this->fetch_playlist_items_api( $pl_id, $s['api_key'], __( 'Добірка екранізацій', 'ua-youtube-channel' ) );
						if ( ! is_wp_error( $res ) && ! empty( $res ) ) {
							$push_videos( $res );
							$loaded = true;
						}
					}
					if ( ! $loaded && ! empty( $s['rss_fallback'] ) ) {
						$push_videos( $this->fetch_rss_feed( 'https://www.youtube.com/feeds/videos.xml?playlist_id=' . rawurlencode( $pl_id ), __( 'Добірка екранізацій (RSS)', 'ua-youtube-channel' ) ) );
					}
				} else {
					$cid = $this->resolve_channel_id_without_api( $src );
					if ( $cid ) {
						$push_videos( $this->fetch_rss_feed( 'https://www.youtube.com/feeds/videos.xml?channel_id=' . rawurlencode( $cid ), __( 'Зовнішній канал (RSS)', 'ua-youtube-channel' ) ) );
					}
				}
			}
		}

		// 3. Автопошук фільмів-екранізацій українською через YouTube Data API v3.
		if ( ! empty( $s['enable_yt_search'] ) && ! empty( $s['api_key'] ) && ! empty( $s['search_queries'] ) ) {
			$push_videos( $this->fetch_youtube_search_adaptations( $s['api_key'], $s['search_queries'], $s['exclude_keywords'] ) );
		}

		set_transient( self::CACHE, $videos, HOUR_IN_SECONDS * absint( $s['cache_hours'] ) );
		return $videos;
	}

	private function get_adaptations_catalog( $force = false ) {
		$cached = get_transient( self::CACHE_CATALOG );
		if ( ! $force && is_array( $cached ) ) {
			return $cached;
		}
		$s = $this->settings();
		if ( empty( $s['enable_wikidata'] ) ) {
			return array();
		}

		$sparql = 'SELECT ?film ?filmLabel ?bookLabel ?authorLabel ?year ?yt WHERE {
  ?film wdt:P31 wd:Q11424 ;
        wdt:P144 ?book ;
        wdt:P364 wd:Q8798 .
  OPTIONAL { ?book wdt:P50 ?author . }
  OPTIONAL { ?film wdt:P577 ?pub . BIND(YEAR(?pub) AS ?year) }
  OPTIONAL { ?film wdt:P1651 ?yt . }
  SERVICE wikibase:label { bd:serviceParam wikibase:language "uk,en". }
} ORDER BY DESC(?year) LIMIT 40';

		$url      = add_query_arg( array( 'query' => $sparql, 'format' => 'json' ), 'https://query.wikidata.org/sparql' );
		$response = wp_remote_get( $url, array( 'timeout' => 20, 'user-agent' => 'UAYoutubeChannelWP/2.0' ) );
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return array();
		}
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( empty( $data['results']['bindings'] ) ) {
			return array();
		}

		$items = array();
		$seen  = array();
		foreach ( $data['results']['bindings'] as $row ) {
			$title = isset( $row['filmLabel']['value'] ) ? sanitize_text_field( $row['filmLabel']['value'] ) : '';
			if ( ! $title || 0 === strpos( $title, 'Q' ) || isset( $seen[ $title ] ) ) {
				continue;
			}
			$seen[ $title ] = true;
			$yt             = isset( $row['yt']['value'] ) ? sanitize_text_field( $row['yt']['value'] ) : '';
			$book           = isset( $row['bookLabel']['value'] ) ? sanitize_text_field( $row['bookLabel']['value'] ) : '';
			$author         = isset( $row['authorLabel']['value'] ) ? sanitize_text_field( $row['authorLabel']['value'] ) : '';
			$year           = isset( $row['year']['value'] ) ? sanitize_text_field( $row['year']['value'] ) : '';
			$items[]        = array(
				'title'  => $title,
				'book'   => ( $book && 0 !== strpos( $book, 'Q' ) ) ? $book : '',
				'author' => ( $author && 0 !== strpos( $author, 'Q' ) ) ? $author : '',
				'year'   => $year,
				'yt'     => $yt,
				'url'    => $yt ? 'https://www.youtube.com/watch?v=' . rawurlencode( $yt ) : 'https://www.youtube.com/results?search_query=' . rawurlencode( $title . ' фільм українською' ),
			);
		}

		set_transient( self::CACHE_CATALOG, $items, HOUR_IN_SECONDS * max( 6, absint( $s['cache_hours'] ) ) );
		return $items;
	}

	public function register_assets() {
		wp_register_style( 'uaytc-style', false, array(), self::VERSION );
		wp_add_inline_style(
			'uaytc-style',
			'.uaytc-toolbar{display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between;margin-bottom:18px}' .
			'.uaytc-search{flex:1 1 240px;max-width:360px;padding:8px 12px;border:1px solid #d1d5db;border-radius:6px;font-size:14px}' .
			'.uaytc-list{display:grid;grid-template-columns:repeat(var(--uaytc-cols,3),minmax(0,1fr));gap:22px}' .
			'.uaytc-list.uaytc-row{display:flex;overflow-x:auto;scroll-snap-type:x mandatory;padding-bottom:12px}' .
			'.uaytc-list.uaytc-row .uaytc-card{flex:0 0 min(300px,80vw);scroll-snap-align:start}' .
			'.uaytc-card{min-width:0}' .
			'.uaytc-thumb{display:block;position:relative;width:100%;padding:0;border:0;background:#111;cursor:pointer;aspect-ratio:16/9;overflow:hidden;border-radius:6px}' .
			'.uaytc-thumb img{display:block;width:100%;height:100%;object-fit:cover}' .
			'.uaytc-play{position:absolute;left:50%;top:50%;transform:translate(-50%,-50%);background:#d00;color:#fff;border-radius:12px;padding:8px 17px;font-size:22px}' .
			'.uaytc-player{position:absolute;inset:0;width:100%;height:100%;border:0}' .
			'.uaytc-title{margin:10px 0 4px;font-size:1.05em;line-height:1.35}' .
			'.uaytc-title a{text-decoration:none}' .
			'.uaytc-meta{font-size:.82em;opacity:.72;margin-bottom:4px}' .
			'.uaytc-description{font-size:.9em;margin-top:6px;line-height:1.45}' .
			'.uaytc-pagination{display:flex;gap:8px;justify-content:center;flex-wrap:wrap;margin:25px 0}' .
			'.uaytc-pagination a,.uaytc-pagination span{padding:6px 11px;border:1px solid #ddd;text-decoration:none;border-radius:4px}' .
			'.uaytc-pagination .current{font-weight:bold;background:#eee}' .
			'.uaytc-catalog{display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:16px}' .
			'.uaytc-catalog-card{border:1px solid #e5e7eb;border-radius:8px;padding:14px}' .
			'@media(max-width:900px){.uaytc-list{grid-template-columns:repeat(min(2,var(--uaytc-cols,3)),minmax(0,1fr))}}' .
			'@media(max-width:560px){.uaytc-list:not(.uaytc-row){grid-template-columns:1fr}}'
		);

		wp_register_script( 'uaytc-script', false, array(), self::VERSION, true );
		wp_add_inline_script(
			'uaytc-script',
			'document.addEventListener("click",function(e){var b=e.target.closest(".uaytc-thumb");if(!b||b.dataset.loaded)return;var id=b.dataset.video;if(!id)return;b.dataset.loaded="1";var f=document.createElement("iframe");f.className="uaytc-player";f.src="https://www.youtube-nocookie.com/embed/"+encodeURIComponent(id)+"?autoplay=1";f.title=b.dataset.title||"YouTube video";f.allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share";f.allowFullscreen=true;b.appendChild(f);});' .
			'document.addEventListener("input",function(e){var inp=e.target.closest(".uaytc-search");if(!inp)return;var q=inp.value.trim().toLowerCase();var wrap=inp.closest(".uaytc-wrapper");if(!wrap)return;wrap.querySelectorAll(".uaytc-card").forEach(function(c){var txt=(c.textContent||"").toLowerCase();c.style.display=!q||txt.indexOf(q)!==-1?"":"none";});});'
		);
	}

	public function shortcode( $atts ) {
		$s    = $this->settings();
		$atts = shortcode_atts(
			array(
				'limit'   => $s['per_page'],
				'layout'  => $s['layout'],
				'columns' => $s['columns'],
			),
			$atts,
			'ua_youtube_channel'
		);

		$videos = $this->get_videos();
		if ( is_wp_error( $videos ) ) {
			return current_user_can( 'manage_options' ) ? '<p class="uaytc-error">' . esc_html( $videos->get_error_message() ) . '</p>' : '';
		}
		if ( empty( $videos ) ) {
			return '<p>' . esc_html__( 'Відео поки не знайдено.', 'ua-youtube-channel' ) . '</p>';
		}

		$limit   = max( 1, min( 100, absint( $atts['limit'] ) ) );
		$page    = isset( $_GET['uaytc_page'] ) ? max( 1, absint( wp_unslash( $_GET['uaytc_page'] ) ) ) : 1;
		$total   = count( $videos );
		$pages   = (int) ceil( $total / $limit );
		$page    = min( $page, max( 1, $pages ) );
		$visible = array_slice( $videos, ( $page - 1 ) * $limit, $limit );
		$layout  = ( 'row' === $atts['layout'] ) ? 'row' : 'grid';
		$columns = max( 1, min( 6, absint( $atts['columns'] ) ) );

		wp_enqueue_style( 'uaytc-style' );
		wp_enqueue_script( 'uaytc-script' );

		$out = '<div class="uaytc-wrapper">';
		if ( ! empty( $s['show_filter_bar'] ) ) {
			$out .= '<div class="uaytc-toolbar"><input type="search" class="uaytc-search" placeholder="' . esc_attr__( 'Пошук за назвою фільму або автором…', 'ua-youtube-channel' ) . '" aria-label="' . esc_attr__( 'Пошук відео', 'ua-youtube-channel' ) . '"></div>';
		}
		$out .= '<div class="uaytc-list' . ( 'row' === $layout ? ' uaytc-row' : '' ) . '" style="--uaytc-cols:' . esc_attr( $columns ) . '">';

		foreach ( $visible as $video ) {
			$out .= '<article class="uaytc-card">';
			$out .= '<button type="button" class="uaytc-thumb" data-video="' . esc_attr( $video['id'] ) . '" data-title="' . esc_attr( $video['title'] ) . '" aria-label="' . esc_attr( sprintf( __( 'Відтворити відео: %s', 'ua-youtube-channel' ), $video['title'] ) ) . '"><img loading="lazy" decoding="async" src="' . esc_url( $video['thumbnail'] ) . '" alt="' . esc_attr( $video['title'] ) . '"><span class="uaytc-play" aria-hidden="true">▶</span></button>';
			$out .= '<h3 class="uaytc-title"><a href="' . esc_url( $video['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $video['title'] ) . '</a></h3>';

			$meta_parts = array();
			if ( ! empty( $video['source'] ) ) {
				$meta_parts[] = esc_html( $video['source'] );
			}
			if ( ! empty( $s['show_date'] ) && ! empty( $video['date'] ) ) {
				$meta_parts[] = '<time datetime="' . esc_attr( $video['date'] ) . '">' . esc_html( mysql2date( get_option( 'date_format' ), $video['date'] ) ) . '</time>';
			}
			if ( ! empty( $meta_parts ) ) {
				$out .= '<div class="uaytc-meta">' . implode( ' · ', $meta_parts ) . '</div>';
			}

			if ( ! empty( $s['show_description'] ) && ! empty( $video['description'] ) ) {
				$description = wp_trim_words( $video['description'], absint( $s['description_words'] ), '…' );
				$out        .= '<div class="uaytc-description">' . esc_html( $description ) . '</div>';
			}
			$out .= '</article>';
		}
		$out .= '</div>';

		if ( $pages > 1 ) {
			$base = remove_query_arg( 'uaytc_page' );
			$out .= '<nav class="uaytc-pagination" aria-label="' . esc_attr__( 'Навігація відео', 'ua-youtube-channel' ) . '">';
			for ( $i = 1; $i <= $pages; $i++ ) {
				if ( $i === $page ) {
					$out .= '<span class="current" aria-current="page">' . esc_html( $i ) . '</span>';
				} else {
					$out .= '<a href="' . esc_url( add_query_arg( 'uaytc_page', $i, $base ) ) . '">' . esc_html( $i ) . '</a>';
				}
			}
			$out .= '</nav>';
		}
		$out .= '</div>';
		return $out;
	}

	public function adaptations_shortcode() {
		$items = $this->get_adaptations_catalog();
		if ( empty( $items ) ) {
			return '<p>' . esc_html__( 'Каталог екранізацій тимчасово порожній або вимкнений у налаштуваннях.', 'ua-youtube-channel' ) . '</p>';
		}
		wp_enqueue_style( 'uaytc-style' );
		wp_enqueue_script( 'uaytc-script' );

		$out = '<div class="uaytc-catalog">';
		foreach ( $items as $item ) {
			$out .= '<article class="uaytc-catalog-card">';
			if ( ! empty( $item['yt'] ) ) {
				$out .= '<button type="button" class="uaytc-thumb" data-video="' . esc_attr( $item['yt'] ) . '" data-title="' . esc_attr( $item['title'] ) . '" aria-label="' . esc_attr( sprintf( __( 'Відтворити відео: %s', 'ua-youtube-channel' ), $item['title'] ) ) . '"><img loading="lazy" decoding="async" src="https://i.ytimg.com/vi/' . esc_attr( $item['yt'] ) . '/hqdefault.jpg" alt="' . esc_attr( $item['title'] ) . '"><span class="uaytc-play" aria-hidden="true">▶</span></button>';
			}
			$out .= '<h3 class="uaytc-title"><a href="' . esc_url( $item['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $item['title'] ) . '</a></h3>';
			$meta = array();
			if ( ! empty( $item['book'] ) ) {
				$meta[] = sprintf( __( 'Книга: %s', 'ua-youtube-channel' ), $item['book'] );
			}
			if ( ! empty( $item['author'] ) ) {
				$meta[] = $item['author'];
			}
			if ( ! empty( $item['year'] ) ) {
				$meta[] = $item['year'];
			}
			if ( ! empty( $meta ) ) {
				$out .= '<div class="uaytc-meta">' . esc_html( implode( ' · ', $meta ) ) . '</div>';
			}
			$out .= '</article>';
		}
		$out .= '</div>';
		return $out;
	}
}

new UA_YouTube_Channel();
require_once __DIR__ . '/ua-repo-updater.php';
new UA_Repo_Updater( __FILE__, 'portallcomua/UA-YouTube-Channel', 'ua-youtube-channel', '2.0.0', 'ua-youtube-channel.zip', 'UA YouTube Channel' );

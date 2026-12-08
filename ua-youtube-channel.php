<?php
/**
 * Plugin Name: UA YouTube Channel
 * Description: Displays and synchronizes videos from a YouTube channel using a shortcode.
 * Version: 1.0.4
 * Author: UAServer
 * Author URI: https://uaserver.pp.ua/
 * Text Domain: ua-youtube-channel
 * Domain Path: /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class UA_YouTube_Channel {
	const VERSION = '1.0.3';
	const OPTION  = 'uaytc_settings';
	const CACHE   = 'uaytc_videos';

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'admin_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_shortcode( 'ua_youtube_channel', array( $this, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
		add_action( 'admin_post_uaytc_refresh', array( $this, 'refresh_cache' ) );
	}

	public static function defaults() {
		return array(
			'channel_url'   => '',
			'api_key'       => '',
			'layout'        => 'grid',
			'columns'       => 3,
			'per_page'      => 12,
			'show_date'     => 1,
			'show_description' => 1,
			'description_words' => 35,
			'cache_hours'   => 6,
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
		$out = array();
		$url = isset( $input['channel_url'] ) ? trim( esc_url_raw( $input['channel_url'] ) ) : '';
		if ( $url && ! preg_match( '~^https?://(www\.)?(youtube\.com|m\.youtube\.com)/~i', $url ) ) {
			add_settings_error( self::OPTION, 'invalid_channel', __( 'Вкажіть посилання саме на YouTube-канал.', 'ua-youtube-channel' ) );
			$url = '';
		}
		$out['channel_url'] = $url;
		$out['api_key'] = isset( $input['api_key'] ) ? sanitize_text_field( $input['api_key'] ) : '';
		$out['layout'] = ( isset( $input['layout'] ) && 'row' === $input['layout'] ) ? 'row' : 'grid';
		$out['columns'] = isset( $input['columns'] ) ? max( 1, min( 6, absint( $input['columns'] ) ) ) : $defaults['columns'];
		$out['per_page'] = isset( $input['per_page'] ) ? max( 1, min( 100, absint( $input['per_page'] ) ) ) : $defaults['per_page'];
		$out['show_date'] = empty( $input['show_date'] ) ? 0 : 1;
		$out['show_description'] = empty( $input['show_description'] ) ? 0 : 1;
		$out['description_words'] = isset( $input['description_words'] ) ? max( 5, min( 150, absint( $input['description_words'] ) ) ) : $defaults['description_words'];
		$out['cache_hours'] = isset( $input['cache_hours'] ) ? max( 1, min( 48, absint( $input['cache_hours'] ) ) ) : $defaults['cache_hours'];
		delete_transient( self::CACHE );
		return $out;
	}

	public function settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s = $this->settings();
		$refresh_url = wp_nonce_url( admin_url( 'admin-post.php?action=uaytc_refresh' ), 'uaytc_refresh' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'UA YouTube Channel', 'ua-youtube-channel' ); ?></h1>
			<p><?php esc_html_e( 'Вкажіть публічний YouTube-канал і ключ YouTube Data API. Плагін синхронізує до 500 останніх відео каналу; окремі сторінки для відео не створюються.', 'ua-youtube-channel' ); ?></p>
			<form method="post" action="options.php">
				<?php settings_fields( 'uaytc_settings_group' ); ?>
				<table class="form-table" role="presentation">
					<tr><th scope="row"><label for="uaytc_channel_url"><?php esc_html_e( 'Посилання на канал', 'ua-youtube-channel' ); ?></label></th>
						<td><input id="uaytc_channel_url" class="regular-text" type="url" name="<?php echo esc_attr( self::OPTION ); ?>[channel_url]" value="<?php echo esc_attr( $s['channel_url'] ); ?>" placeholder="https://www.youtube.com/@bookmarketppua" required></td></tr>
					<tr><th scope="row"><label for="uaytc_api_key"><?php esc_html_e( 'YouTube API Key', 'ua-youtube-channel' ); ?></label></th><td><input id="uaytc_api_key" class="regular-text" type="password" autocomplete="new-password" name="<?php echo esc_attr( self::OPTION ); ?>[api_key]" value="<?php echo esc_attr( $s['api_key'] ); ?>"><p class="description"><?php esc_html_e( 'Потрібен для отримання повного списку відео. Створюється в Google Cloud Console для YouTube Data API v3.', 'ua-youtube-channel' ); ?></p></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Вигляд', 'ua-youtube-channel' ); ?></th>
						<td><select name="<?php echo esc_attr( self::OPTION ); ?>[layout]"><option value="grid" <?php selected( $s['layout'], 'grid' ); ?>><?php esc_html_e( 'Колонки (сітка)', 'ua-youtube-channel' ); ?></option><option value="row" <?php selected( $s['layout'], 'row' ); ?>><?php esc_html_e( 'Один горизонтальний рядок', 'ua-youtube-channel' ); ?></option></select></td></tr>
					<tr><th scope="row"><label for="uaytc_columns"><?php esc_html_e( 'Кількість колонок', 'ua-youtube-channel' ); ?></label></th><td><input id="uaytc_columns" type="number" min="1" max="6" name="<?php echo esc_attr( self::OPTION ); ?>[columns]" value="<?php echo esc_attr( $s['columns'] ); ?>"> <span class="description"><?php esc_html_e( 'Для вигляду «Колонки». На телефоні автоматично адаптується.', 'ua-youtube-channel' ); ?></span></td></tr>
					<tr><th scope="row"><label for="uaytc_per_page"><?php esc_html_e( 'Відео на сторінці', 'ua-youtube-channel' ); ?></label></th><td><input id="uaytc_per_page" type="number" min="1" max="100" name="<?php echo esc_attr( self::OPTION ); ?>[per_page]" value="<?php echo esc_attr( $s['per_page'] ); ?>"></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Додаткова інформація', 'ua-youtube-channel' ); ?></th><td><label><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[show_date]" value="1" <?php checked( $s['show_date'] ); ?>> <?php esc_html_e( 'Показувати дату публікації', 'ua-youtube-channel' ); ?></label><br><label><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[show_description]" value="1" <?php checked( $s['show_description'] ); ?>> <?php esc_html_e( 'Показувати опис під відео', 'ua-youtube-channel' ); ?></label></td></tr>
					<tr><th scope="row"><label for="uaytc_description_words"><?php esc_html_e( 'Довжина опису (слів)', 'ua-youtube-channel' ); ?></label></th><td><input id="uaytc_description_words" type="number" min="5" max="150" name="<?php echo esc_attr( self::OPTION ); ?>[description_words]" value="<?php echo esc_attr( $s['description_words'] ); ?>"></td></tr>
					<tr><th scope="row"><label for="uaytc_cache_hours"><?php esc_html_e( 'Оновлювати список кожні (годин)', 'ua-youtube-channel' ); ?></label></th><td><input id="uaytc_cache_hours" type="number" min="1" max="48" name="<?php echo esc_attr( self::OPTION ); ?>[cache_hours]" value="<?php echo esc_attr( $s['cache_hours'] ); ?>"></td></tr>
				</table>
				<?php submit_button( __( 'Зберегти налаштування', 'ua-youtube-channel' ) ); ?>
			</form>
			<hr><h2><?php esc_html_e( 'Виведення на сторінці', 'ua-youtube-channel' ); ?></h2>
			<p><code>[ua_youtube_channel]</code></p>
			<p><?php esc_html_e( 'Додайте цей шорткод на сторінку «Екранізації».', 'ua-youtube-channel' ); ?></p>
			<p><a class="button" href="<?php echo esc_url( $refresh_url ); ?>"><?php esc_html_e( 'Оновити список відео зараз', 'ua-youtube-channel' ); ?></a></p>
			<?php if ( ! empty( $s['channel_url'] ) ) : ?>
				<p class="description"><?php esc_html_e( 'Після збереження налаштувань список оновиться автоматично. Якщо канал не вдається прочитати, перевірте, чи він публічний.', 'ua-youtube-channel' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	public function refresh_cache() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Недостатньо прав.', 'ua-youtube-channel' ) );
		}
		check_admin_referer( 'uaytc_refresh' );
		delete_transient( self::CACHE );
		$this->get_videos( true );
		wp_safe_redirect( add_query_arg( array( 'page' => 'ua-youtube-channel', 'uaytc_refreshed' => '1' ), admin_url( 'options-general.php' ) ) );
		exit;
	}

	private function api_get( $endpoint, $params, $api_key ) {
		$params['key'] = $api_key;
		$url = add_query_arg( $params, 'https://www.googleapis.com/youtube/v3/' . $endpoint );
		$response = wp_remote_get( $url, array( 'timeout' => 25 ) );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $code || ! is_array( $data ) ) {
			$message = isset( $data['error']['message'] ) ? $data['error']['message'] : __( 'YouTube API повернув помилку.', 'ua-youtube-channel' );
			$reason = isset( $data['error']['errors'][0]['reason'] ) ? $data['error']['errors'][0]['reason'] : '';
			if ( $reason ) {
				$message .= ' [' . sanitize_text_field( $reason ) . ']';
			}
			return new WP_Error( 'uaytc_api_error', $message );
		}
		return $data;
	}


	private function get_videos_from_feed( $channel_id, $cache_hours ) {
		if ( ! function_exists( 'fetch_feed' ) ) {
			require_once ABSPATH . WPINC . '/feed.php';
		}
		$feed_url = add_query_arg( 'channel_id', $channel_id, 'https://www.youtube.com/feeds/videos.xml' );
		$feed = fetch_feed( $feed_url );
		if ( is_wp_error( $feed ) ) {
			return $feed;
		}
		$items = $feed->get_items( 0, 15 );
		$videos = array();
		foreach ( (array) $items as $item ) {
			$video_id = '';
			$feed_id = $item->get_id();
			if ( preg_match( '~yt:video:([a-zA-Z0-9_-]{11})~', $feed_id, $match ) ) {
				$video_id = $match[1];
			} else {
				$permalink = $item->get_permalink();
				$query = wp_parse_url( $permalink, PHP_URL_QUERY );
				if ( $query ) {
					parse_str( $query, $query_args );
					if ( ! empty( $query_args['v'] ) && preg_match( '~^[a-zA-Z0-9_-]{11}$~', $query_args['v'] ) ) {
						$video_id = $query_args['v'];
					}
				}
			}
			if ( ! $video_id ) {
				continue;
			}
			$description = $item->get_description();
			$videos[] = array(
				'id' => sanitize_text_field( $video_id ),
				'title' => sanitize_text_field( $item->get_title() ),
				'url' => 'https://www.youtube.com/watch?v=' . rawurlencode( $video_id ),
				'thumbnail' => 'https://i.ytimg.com/vi/' . rawurlencode( $video_id ) . '/hqdefault.jpg',
				'description' => sanitize_textarea_field( wp_strip_all_tags( (string) $description ) ),
				'date' => $item->get_date( 'Y-m-d' ) ? $item->get_date( 'Y-m-d' ) : '',
				'source' => 'rss',
			);
		}
		if ( ! empty( $videos ) ) {
			set_transient( self::CACHE, $videos, HOUR_IN_SECONDS * max( 1, absint( $cache_hours ) ) );
		}
		return $videos;
	}

	private function get_channel_id( $url, $api_key ) {
		$params = array( 'part' => 'id' );
		if ( preg_match( '~youtube\\.com/channel/(UC[a-zA-Z0-9_-]{20,})~', $url, $m ) ) {
			$params['id'] = $m[1];
		} elseif ( preg_match( '~youtube\\.com/@([^/?]+)~', $url, $m ) ) {
			$params['forHandle'] = rawurlencode( $m[1] );
		} elseif ( preg_match( '~youtube\\.com/user/([^/?]+)~', $url, $m ) ) {
			$params['forUsername'] = $m[1];
		} else {
			return new WP_Error( 'uaytc_bad_url', __( 'Підтримуються посилання youtube.com/@handle та youtube.com/channel/ID.', 'ua-youtube-channel' ) );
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

	private function get_videos( $force = false ) {
		$cached = get_transient( self::CACHE );
		if ( ! $force && is_array( $cached ) ) {
			return $cached;
		}
		$s = $this->settings();
		if ( empty( $s['channel_url'] ) ) {
			return new WP_Error( 'uaytc_no_channel', __( 'Спочатку вкажіть посилання на YouTube-канал у налаштуваннях плагіна.', 'ua-youtube-channel' ) );
		}
		if ( empty( $s['api_key'] ) ) {
			return new WP_Error( 'uaytc_no_key', __( 'Додайте YouTube API Key у налаштуваннях. Без нього YouTube не надає повний архів відео каналу.', 'ua-youtube-channel' ) );
		}
		$channel_id = $this->get_channel_id( $s['channel_url'], $s['api_key'] );
		if ( is_wp_error( $channel_id ) ) {
			return $channel_id;
		}
		$channel = $this->api_get( 'channels', array( 'part' => 'contentDetails', 'id' => $channel_id ), $s['api_key'] );
		if ( is_wp_error( $channel ) ) {
			return $channel;
		}
		$uploads = isset( $channel['items'][0]['contentDetails']['relatedPlaylists']['uploads'] ) ? $channel['items'][0]['contentDetails']['relatedPlaylists']['uploads'] : '';
		if ( ! $uploads ) {
			return new WP_Error( 'uaytc_uploads_missing', __( 'Не вдалося знайти список завантажених відео каналу.', 'ua-youtube-channel' ) );
		}

		// Try YouTube's returned uploads playlist first, then the documented UC -> UU fallback.
		$playlist_ids = array( $uploads );
		$derived_uploads = 'UU' . substr( $channel_id, 2 );
		if ( 0 === strpos( $channel_id, 'UC' ) && $derived_uploads !== $uploads ) {
			$playlist_ids[] = $derived_uploads;
		}
		$first_page_data = null;
		foreach ( array_unique( $playlist_ids ) as $playlist_id ) {
			$first_page_data = $this->api_get(
				'playlistItems',
				array( 'part' => 'snippet,contentDetails', 'playlistId' => $playlist_id, 'maxResults' => 50 ),
				$s['api_key']
			);
			if ( ! is_wp_error( $first_page_data ) ) {
				$uploads = $playlist_id;
				break;
			}
		}
		if ( is_wp_error( $first_page_data ) ) {
			// YouTube RSS can still expose recent public uploads when the API uploads playlist is unavailable.
			$rss_videos = $this->get_videos_from_feed( $channel_id, $s['cache_hours'] );
			if ( ! is_wp_error( $rss_videos ) && ! empty( $rss_videos ) ) {
				return $rss_videos;
			}
			$diagnostic = sprintf(
				/* translators: 1: channel ID, 2: playlist IDs tried, 3: YouTube API error. */
				__( 'Не вдалося отримати відео. Channel ID: %1$s. Перевірені playlist ID: %2$s. Відповідь YouTube: %3$s', 'ua-youtube-channel' ),
				sanitize_text_field( $channel_id ),
				sanitize_text_field( implode( ', ', $playlist_ids ) ),
				$first_page_data->get_error_message()
			);
			return new WP_Error( 'uaytc_playlist_lookup_failed', $diagnostic );
		}

		$videos = array();
		$page_token = '';
		$pages = 0;
		$use_first_page = true;
		do {
			if ( $use_first_page ) {
				$data = $first_page_data;
				$use_first_page = false;
			} else {
				$params = array( 'part' => 'snippet,contentDetails', 'playlistId' => $uploads, 'maxResults' => 50 );
				if ( $page_token ) {
					$params['pageToken'] = $page_token;
				}
				$data = $this->api_get( 'playlistItems', $params, $s['api_key'] );
				if ( is_wp_error( $data ) ) {
					return $data;
				}
			}
			foreach ( (array) $data['items'] as $item ) {
				$snippet = isset( $item['snippet'] ) ? $item['snippet'] : array();
				$id = isset( $item['contentDetails']['videoId'] ) ? $item['contentDetails']['videoId'] : '';
				if ( ! $id || empty( $snippet['title'] ) || 'Private video' === $snippet['title'] || 'Deleted video' === $snippet['title'] ) {
					continue;
				}
				$thumbs = isset( $snippet['thumbnails'] ) ? $snippet['thumbnails'] : array();
				$thumb = isset( $thumbs['high']['url'] ) ? $thumbs['high']['url'] : ( isset( $thumbs['medium']['url'] ) ? $thumbs['medium']['url'] : 'https://i.ytimg.com/vi/' . $id . '/hqdefault.jpg' );
				$videos[] = array(
					'id' => sanitize_text_field( $id ),
					'title' => sanitize_text_field( $snippet['title'] ),
					'url' => 'https://www.youtube.com/watch?v=' . rawurlencode( $id ),
					'thumbnail' => esc_url_raw( $thumb ),
					'description' => isset( $snippet['description'] ) ? sanitize_textarea_field( $snippet['description'] ) : '',
					'date' => isset( $snippet['publishedAt'] ) ? substr( $snippet['publishedAt'], 0, 10 ) : '',
				);
				if ( count( $videos ) >= 500 ) {
					break;
				}
			}
			$page_token = isset( $data['nextPageToken'] ) ? $data['nextPageToken'] : '';
			$pages++;
		} while ( $page_token && $pages < 10 && count( $videos ) < 500 );
		set_transient( self::CACHE, $videos, HOUR_IN_SECONDS * absint( $s['cache_hours'] ) );
		return $videos;
	}

	public function register_assets() {
		wp_register_style( 'uaytc-style', false, array(), self::VERSION );
		wp_add_inline_style( 'uaytc-style', '.uaytc-list{display:grid;grid-template-columns:repeat(var(--uaytc-cols,3),minmax(0,1fr));gap:22px}.uaytc-list.uaytc-row{display:flex;overflow-x:auto;scroll-snap-type:x mandatory;padding-bottom:12px}.uaytc-list.uaytc-row .uaytc-card{flex:0 0 min(300px,80vw);scroll-snap-align:start}.uaytc-card{min-width:0}.uaytc-thumb{display:block;position:relative;width:100%;padding:0;border:0;background:#111;cursor:pointer;aspect-ratio:16/9;overflow:hidden}.uaytc-thumb img{display:block;width:100%;height:100%;object-fit:cover}.uaytc-play{position:absolute;left:50%;top:50%;transform:translate(-50%,-50%);background:#d00;color:#fff;border-radius:12px;padding:8px 17px;font-size:22px}.uaytc-player{position:absolute;inset:0;width:100%;height:100%;border:0}.uaytc-title{margin:10px 0 5px;font-size:1.05em}.uaytc-title a{text-decoration:none}.uaytc-date{font-size:.85em;opacity:.7}.uaytc-description{font-size:.92em;margin-top:7px}.uaytc-pagination{display:flex;gap:8px;justify-content:center;flex-wrap:wrap;margin:25px 0}.uaytc-pagination a,.uaytc-pagination span{padding:6px 11px;border:1px solid #ddd;text-decoration:none}.uaytc-pagination .current{font-weight:bold;background:#eee}@media(max-width:900px){.uaytc-list{grid-template-columns:repeat(min(2,var(--uaytc-cols,3)),minmax(0,1fr))}}@media(max-width:560px){.uaytc-list:not(.uaytc-row){grid-template-columns:1fr}}' );
		wp_register_script( 'uaytc-script', false, array(), self::VERSION, true );
		wp_add_inline_script( 'uaytc-script', 'document.addEventListener("click",function(e){var b=e.target.closest(".uaytc-thumb");if(!b||b.dataset.loaded)return;var id=b.dataset.video;if(!id)return;b.dataset.loaded="1";var f=document.createElement("iframe");f.className="uaytc-player";f.src="https://www.youtube-nocookie.com/embed/"+encodeURIComponent(id)+"?autoplay=1";f.title=b.dataset.title||"YouTube video";f.allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share";f.allowFullscreen=true;b.appendChild(f);});' );
	}

	public function shortcode( $atts ) {
		$s = $this->settings();
		$atts = shortcode_atts( array(
			'limit' => $s['per_page'],
			'layout' => $s['layout'],
			'columns' => $s['columns'],
		), $atts, 'ua_youtube_channel' );
		$videos = $this->get_videos();
		if ( is_wp_error( $videos ) ) {
			return current_user_can( 'manage_options' ) ? '<p class="uaytc-error">' . esc_html( $videos->get_error_message() ) . '</p>' : '';
		}
		if ( empty( $videos ) ) {
			return '<p>' . esc_html__( 'Відео поки не знайдено.', 'ua-youtube-channel' ) . '</p>';
		}
		$limit = max( 1, min( 100, absint( $atts['limit'] ) ) );
		$page = isset( $_GET['uaytc_page'] ) ? max( 1, absint( wp_unslash( $_GET['uaytc_page'] ) ) ) : 1;
		$total = count( $videos );
		$pages = (int) ceil( $total / $limit );
		$page = min( $page, max( 1, $pages ) );
		$visible = array_slice( $videos, ( $page - 1 ) * $limit, $limit );
		$layout = ( 'row' === $atts['layout'] ) ? 'row' : 'grid';
		$columns = max( 1, min( 6, absint( $atts['columns'] ) ) );
		wp_enqueue_style( 'uaytc-style' );
		wp_enqueue_script( 'uaytc-script' );
		$out = '';
		if ( ! empty( $videos[0]['source'] ) && 'rss' === $videos[0]['source'] ) {
			$out .= '<p class="uaytc-source-note">' . esc_html__( 'Показано останні публічні відео через резервний RSS-канал YouTube. Повний архів стане доступним, коли YouTube API надасть доступ до списку завантажень.', 'ua-youtube-channel' ) . '</p>';
		}
		$out .= '<div class="uaytc-list' . ( 'row' === $layout ? ' uaytc-row' : '' ) . '" style="--uaytc-cols:' . esc_attr( $columns ) . '">';
		foreach ( $visible as $video ) {
			$out .= '<article class="uaytc-card">';
			$out .= '<button type="button" class="uaytc-thumb" data-video="' . esc_attr( $video['id'] ) . '" data-title="' . esc_attr( $video['title'] ) . '" aria-label="' . esc_attr( sprintf( __( 'Відтворити відео: %s', 'ua-youtube-channel' ), $video['title'] ) ) . '"><img loading="lazy" decoding="async" src="' . esc_url( $video['thumbnail'] ) . '" alt="' . esc_attr( $video['title'] ) . '"><span class="uaytc-play" aria-hidden="true">▶</span></button>';
			$out .= '<h3 class="uaytc-title"><a href="' . esc_url( $video['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $video['title'] ) . '</a></h3>';
			if ( ! empty( $s['show_date'] ) && $video['date'] ) {
				$out .= '<time class="uaytc-date" datetime="' . esc_attr( $video['date'] ) . '">' . esc_html( mysql2date( get_option( 'date_format' ), $video['date'] ) ) . '</time>';
			}
			if ( ! empty( $s['show_description'] ) && $video['description'] ) {
				$description = wp_trim_words( $video['description'], absint( $s['description_words'] ), '…' );
				$out .= '<div class="uaytc-description">' . esc_html( $description ) . '</div>';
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
		return $out;
	}
}

new UA_YouTube_Channel();

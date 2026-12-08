<?php
/**
 * Plugin Name: UA YouTube Channel
 * Description: Automatically displays videos from a public YouTube channel using a shortcode. No YouTube API key required.
 * Version: 1.0.0
 * Author: UAServer
 * Author URI: https://uaserver.pp.ua/
 * Text Domain: ua-youtube-channel
 * Domain Path: /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class UA_YouTube_Channel {
	const VERSION = '1.0.0';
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
			<p><?php esc_html_e( 'Вкажіть публічний YouTube-канал. Плагін отримуватиме його відео автоматично через відкриту RSS-стрічку — API-ключ не потрібен.', 'ua-youtube-channel' ); ?></p>
			<form method="post" action="options.php">
				<?php settings_fields( 'uaytc_settings_group' ); ?>
				<table class="form-table" role="presentation">
					<tr><th scope="row"><label for="uaytc_channel_url"><?php esc_html_e( 'Посилання на канал', 'ua-youtube-channel' ); ?></label></th>
						<td><input id="uaytc_channel_url" class="regular-text" type="url" name="<?php echo esc_attr( self::OPTION ); ?>[channel_url]" value="<?php echo esc_attr( $s['channel_url'] ); ?>" placeholder="https://www.youtube.com/@bookmarketppua" required></td></tr>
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

	private function resolve_channel_id( $url ) {
		if ( preg_match( '~youtube\.com/channel/(UC[a-zA-Z0-9_-]{20,})~', $url, $m ) ) {
			return $m[1];
		}
		$response = wp_remote_get( $url, array(
			'timeout' => 15,
			'redirection' => 3,
			'user-agent' => 'Mozilla/5.0 (compatible; UAYouTubeChannel/1.0; WordPress)',
		) );
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return '';
		}
		$html = wp_remote_retrieve_body( $response );
		$patterns = array(
			'~"channelId"\s*:\s*"(UC[a-zA-Z0-9_-]{20,})"~',
			'~"externalId"\s*:\s*"(UC[a-zA-Z0-9_-]{20,})"~',
			'~itemprop=["\']channelId["\']\s+content=["\'](UC[a-zA-Z0-9_-]{20,})["\']~i',
			'~/channel/(UC[a-zA-Z0-9_-]{20,})~',
		);
		foreach ( $patterns as $pattern ) {
			if ( preg_match( $pattern, $html, $m ) ) {
				return $m[1];
			}
		}
		return '';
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
		require_once ABSPATH . WPINC . '/feed.php';
		$channel_id = $this->resolve_channel_id( $s['channel_url'] );
		if ( ! $channel_id ) {
			return new WP_Error( 'uaytc_channel_id', __( 'Не вдалося визначити ID каналу. Перевірте посилання та доступність каналу.', 'ua-youtube-channel' ) );
		}
		$feed = fetch_feed( 'https://www.youtube.com/feeds/videos.xml?channel_id=' . rawurlencode( $channel_id ) );
		if ( is_wp_error( $feed ) ) {
			return $feed;
		}
		$items = $feed->get_items( 0, 500 );
		$videos = array();
		foreach ( $items as $item ) {
			$link = $item->get_link();
			if ( ! preg_match( '~(?:v=|youtu\.be/)([a-zA-Z0-9_-]{11})~', $link, $match ) ) {
				continue;
			}
			$id = $match[1];
			$description = wp_strip_all_tags( html_entity_decode( $item->get_description(), ENT_QUOTES, get_bloginfo( 'charset' ) ) );
			$videos[] = array(
				'id' => $id,
				'title' => sanitize_text_field( $item->get_title() ),
				'url' => 'https://www.youtube.com/watch?v=' . $id,
				'thumbnail' => 'https://i.ytimg.com/vi/' . $id . '/hqdefault.jpg',
				'description' => sanitize_text_field( $description ),
				'date' => $item->get_date( 'Y-m-d' ),
			);
		}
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
		$out = '<div class="uaytc-list' . ( 'row' === $layout ? ' uaytc-row' : '' ) . '" style="--uaytc-cols:' . esc_attr( $columns ) . '">';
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

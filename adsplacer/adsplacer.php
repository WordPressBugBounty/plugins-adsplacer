<?php
/**
	Plugin Name: AdsPlace'r
	Plugin URI: https://wpshop.ru/
	Description: Manage ad blocks in the articles separately for visitors to the PC and mobile OS
	Author: WPShop.ru
	Version: 1.2.0
	Requires at least: 6.0
	Requires PHP: 7.4
	Author URI: https://wpshop.ru/
	Text Domain: adsplacer
	Domain Path: /languages
	License: GPLv2 or later
*/

// Original contributor: mojWP.
defined('ABSPATH') or die('No script kiddies please!');

define('ADSPLACER_VERSION', '1.2.0');
define('ADSPLACER_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('ADSPLACER_PLUGIN_URL', plugin_dir_url(__FILE__));

class AdsPlacer {

	public $ads = array();
	public $device = false;

	public function __construct() {
		add_action('plugins_loaded', array($this, 'init_texdomain'));

		register_activation_hook(__FILE__, array($this, 'activation'));
		register_deactivation_hook(__FILE__, array($this, 'deactivation'));

		add_action('admin_enqueue_scripts',	array($this, 'admin_enqueue_scripts'));
		add_action('admin_menu', array($this, 'register_pages'));
		add_action('add_meta_boxes', array($this, 'add_metabox'));
		add_action('save_post_post', array($this, 'save_post'));

		$this->get_settings();

		add_filter('the_content', array($this, 'paste_ads_in_post'), 25);
		add_action('plugins_loaded', array($this, 'add_shortcodes'));
	}

	public function add_shortcodes() {
		$ads_shortcodes = array();
		for ($i=1; $i <= 5; $i++) {
			$ads_shortcodes['pc']['ads-pc-'.$i] = $this->ads['pc']['custom']['ads-'.$i];
			$ads_shortcodes['mobile']['ads-mob-'.$i] = $this->ads['mobile']['custom']['ads-'.$i];
		}

		global $shortcode_tags;
		global $adsplacer_shortcodes_array;

		$device = $this->get_device();

		foreach ($ads_shortcodes['pc'] as $key => $value) {
			$adsplacer_shortcodes_array[$key] = $device == 'pc' ? $value : '';
			$shortcode_tags[$key] = array($this, 'shortcode_replace');
		}

		foreach ($ads_shortcodes['mobile'] as $key => $value) {
			$adsplacer_shortcodes_array[$key] = $device == 'mobile' ? $value : '';
			$shortcode_tags[$key] = array($this, 'shortcode_replace');
		}
	}

	public function shortcode_replace() {
		$args = func_get_args();
		global $adsplacer_shortcodes_array;
		return stripslashes($adsplacer_shortcodes_array[$args[2]]);
	}

	public function paste_ads_in_post($content) {
		if (is_single()) {
			global $post;
			if (!$post instanceof WP_Post) return $content;
			$ads_exclude = get_post_meta($post->ID, 'adsplacer_ads', true);

			$show_all_ads = $show_before = $show_in = $show_after = true;
			if ($ads_exclude != false) {
				if (isset($ads_exclude['all']) && $ads_exclude['all'] == 'yes') {
					$show_all_ads = false;
				} else {
					$show_before = (isset($ads_exclude['before']) && $ads_exclude['before'] == 'yes') ? false : true;
					$show_in = (isset($ads_exclude['in']) && $ads_exclude['in'] == 'yes') ? false : true;
					$show_after = (isset($ads_exclude['after']) && $ads_exclude['after'] == 'yes') ? false : true;
				}
			}

			if ($show_all_ads !== false) {
				$device = $this->get_device();

				$pc_before = $this->ads[$device]['before'] != '' ? stripslashes($this->ads[$device]['before']) : '';
				$pc_in = $this->ads[$device]['in'] != '' ? stripslashes($this->ads[$device]['in']) : '';
				$pc_after = $this->ads[$device]['after'] != '' ? stripslashes($this->ads[$device]['after']) : '';

				if ($pc_in != '' && $show_in !== false) {
					$p_array = explode('</p>', $content);
					$p_count = count($p_array);

					$out_content = '';

					for ($i = 0; $i < $p_count; $i++) {
						if ($i == intval(($p_count / 2) - 1.5)) {
							$out_content .= $p_array[$i] . '</p><p>' . $pc_in . '</p>';
						} else {
							if ($i != 0) {
								$out_content .= '</p>';
							}
							$out_content .= $p_array[$i];
						}
					}

					$content = $out_content;
				}


				if ($pc_before != '' && $show_before !== false) {
					$content = '<p>' . $pc_before . '</p>' . $content;
				}

				if ($pc_after != '' && $show_after !== false) {
					$content = $content . '<p>' . $pc_after . '</p>';
				}
			}
		}

		return $content;
	}

	public function get_device() {
		if ($this->device === false) {
			$useragent = isset($_SERVER['HTTP_USER_AGENT']) && is_string($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '';
			if (preg_match('/android|mobile|blackberry|nokia|opera mini|cellphone|googlebot-mobile|iemobile|nintendo wii|nitro|playstation|proxinet|sonyericsson|sony|symbian|webos|windows ce|iphone|ipod|ipad|psp|vodafone|wap|xda|avantgo|xbox|kindle|maemo|htc/i', $useragent)) {
				$this->device = 'mobile';
				return 'mobile';
			} else {
				$this->device = 'pc';
				return 'pc';
			}
		} else {
			return $this->device;
		}
	}

	public function register_pages() {
		add_menu_page("AdsPlace'r", "AdsPlace'r", 'manage_options', 'adsplacer', array($this, 'settings_html'), 'dashicons-megaphone');
	}

	public function admin_enqueue_scripts($page) {
		if ($page !== 'toplevel_page_adsplacer' && $page !== 'post.php' && $page !== 'post-new.php') return;
		wp_enqueue_style('adsplacer_backend_style', ADSPLACER_PLUGIN_URL.'assets/css/admin-style.css', array(), ADSPLACER_VERSION);
		wp_enqueue_script('adsplacer_backend_js', ADSPLACER_PLUGIN_URL.'assets/js/jquery.adsplacer.js', array('jquery', 'jquery-ui-tabs'), ADSPLACER_VERSION, true);
	}

	public function add_metabox() {
		add_meta_box('adsplacer_exclude_ads_for_post', 'AdsPlace\'r', array($this, 'exclude_ads'), 'post', 'side');
	}

	public function exclude_ads() {
		global $post;

		$ads_exclude = array();
		foreach (array('all', 'before', 'in', 'after') as $key) {
			$ads_exclude[$key] = array('value' => 'no', 'checked' => '', 'disabled' => '');
		}

		$ads = get_post_meta($post->ID, 'adsplacer_ads', true);
		$c = ' checked="checked"';
		$d = ' disabled';

		if (is_array($ads)) {
			foreach ($ads as $key => $value) {
				if (!isset($ads_exclude[$key])) continue;
				if ($key == 'all') {
					$ads_exclude['all']['value'] = $value;

					if ($value == 'yes') {
						$ads_exclude['all']['checked'] = $c;

						$ads_exclude['before']['disabled'] = $d;
						$ads_exclude['in']['disabled'] = $d;
						$ads_exclude['after']['disabled'] = $d;
					} else {
						$ads_exclude['all']['checked'] = '';

						$ads_exclude['before']['disabled'] = '';
						$ads_exclude['in']['disabled'] = '';
						$ads_exclude['after']['disabled'] = '';
					}
				} else {
					$ads_exclude[$key]['value'] = $value;

					if ($value == 'yes') {
						$ads_exclude[$key]['checked'] = $c;
					} else {
						$ads_exclude[$key]['checked'] = '';
					}
				}
			}
		}

		?>
		<?php wp_nonce_field('adsplacer_save_post', 'adsplacer_post_nonce'); ?>
		<p class="meta-options">
			<label for="adplacer_exclude_all" class="selectit">
				<input class="adsplacer_checkbox" name="adplacer_exclude_all" type="checkbox" value="yes" id="adplacer_exclude_all"<?php checked($ads_exclude['all']['value'], 'yes'); ?>> <?php esc_html_e('Disable all ads in this article', 'adsplacer'); ?>
			</label><br/>
			<label for="adplacer_exclude_before" class="selectit">
				<input class="adsplacer_checkbox" name="adplacer_exclude_before" type="checkbox" value="yes" id="adplacer_exclude_before"<?php checked($ads_exclude['before']['value'], 'yes'); disabled($ads_exclude['all']['value'], 'yes'); ?>> <?php esc_html_e('Disable ads before the article', 'adsplacer'); ?>
			</label><br/>
			<label for="adplacer_exclude_in" class="selectit">
				<input class="adsplacer_checkbox" name="adplacer_exclude_in" type="checkbox" value="yes" id="adplacer_exclude_in"<?php checked($ads_exclude['in']['value'], 'yes'); disabled($ads_exclude['all']['value'], 'yes'); ?>> <?php esc_html_e('Disable ads in the middle of article', 'adsplacer'); ?>
			</label><br/>
			<label for="adplacer_exclude_after" class="selectit">
				<input class="adsplacer_checkbox" name="adplacer_exclude_after" type="checkbox" value="yes" id="adplacer_exclude_after"<?php checked($ads_exclude['after']['value'], 'yes'); disabled($ads_exclude['all']['value'], 'yes'); ?>> <?php esc_html_e('Disable ads after the article', 'adsplacer'); ?>
			</label>
		</p>
		<?php
	}

	public function save_post($post_id) {
		if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
		if (!current_user_can('edit_post', $post_id) || wp_is_post_revision($post_id)) return;
		if (!isset($_POST['adsplacer_post_nonce']) || !is_string($_POST['adsplacer_post_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['adsplacer_post_nonce'])), 'adsplacer_save_post')) return;

		$ads_exclude = array(
			'all' => 'no',
			'before' => 'no',
			'in' => 'no',
			'after' => 'no'
		);

		foreach ($ads_exclude as $key => $exclude) {
			if (isset($_POST['adplacer_exclude_'.$key]) && $_POST['adplacer_exclude_'.$key] == 'yes') {
				$ads_exclude[$key] = 'yes';
			}
		}

		update_post_meta($post_id, 'adsplacer_ads', $ads_exclude);
	}

	public function settings_html() {
		$this->save_settings();
		$content = $this->get_content();
		$this->render_page($content);
	}

	public function get_settings() {
		$defaults = array('before' => '', 'in' => '', 'after' => '', 'custom' => array_fill_keys(array('ads-1', 'ads-2', 'ads-3', 'ads-4', 'ads-5'), ''));
		$stored = get_option('adsplacer_ads', array());
		$stored = is_array($stored) ? $stored : array();
		foreach (array('pc', 'mobile') as $device) {
			$values = isset($stored[$device]) && is_array($stored[$device]) ? $stored[$device] : array();
			$this->ads[$device] = array_merge($defaults, $values);
			$this->ads[$device]['custom'] = array_merge($defaults['custom'], isset($values['custom']) && is_array($values['custom']) ? $values['custom'] : array());
		}
	}

	public function render_page($settings) {
		$pc = $settings['pc'];
		$mobile = $settings['mobile'];

		?>
		<div class="wrap">

			<h1>AdsPlace'r <?php esc_html_e('Settings', 'adsplacer'); ?></h1>


			<?php if (!current_user_can('unfiltered_html')) : ?>
				<div class="notice notice-warning"><p><?php esc_html_e('You need permission to use unfiltered HTML to change advertising code.', 'adsplacer'); ?></p></div>
			<?php endif; ?>
			<form id="adsplacer_settings_form" method="POST" action="">
				<?php wp_nonce_field('adsplacer_save_settings', 'adsplacer_settings_nonce'); ?>
				<div id="adsplacer_settings_tabs">
					<ul>
						<li><a href="#tab-1"><?php esc_html_e('For PC', 'adsplacer'); ?></a></li>
						<li><a href="#tab-2"><?php esc_html_e('For Mobile', 'adsplacer'); ?></a></li>
					</ul>

					<div class="adsplacer-tabs" id="tab-1">
						<?php foreach ($pc['defined'] as $key => $value) { ?>
							<div class="tab-area">
								<h3><?php echo esc_html($value['title']); ?></h3>
								<p><?php echo wp_kses_post($value['description']); ?></p>
								<?php
								$args = array(
									'wpautop' => 0,
									'media_buttons' => 1,
									'textarea_name' => $value['textarea_name'],
									'textarea_rows' => 10,
									'teeny'         => 1,
									'tinymce'       => 1,
									'quicktags'     => array(
										'id' => $key,
										'buttons' => 'strong,em,link,img,ul,ol,li'
									),
								);
								wp_editor($value['content'], $key, $args); ?>
							</div>
						<?php } ?>


						<div style="clear:both"></div>


						<div style="clear:both"></div>


						<div class="custom-ads-tabs">
							<ul>
								<?php foreach ($pc['custom'] as $key => $value) { ?>
									<li><a href="#tab-pc-<?php echo esc_attr($key); ?>"><?php esc_html_e('Code ', 'adsplacer'); ?> <?php echo esc_attr($key); ?></a></li>
								<?php } ?>
							</ul>

							<?php foreach ($pc['custom'] as $key => $value) { ?>
								<div class="custom-ads-tab-area" id="tab-pc-<?php echo esc_attr($key); ?>">
									<h3><?php echo esc_html($value['title']); ?></h3>
									<p><?php echo wp_kses_post($value['description']); ?></p>
									<?php
									$args = array(
										'wpautop' => 0,
										'media_buttons' => 1,
										'textarea_name' => 'pc[ads-' . $key . ']',
										'textarea_rows' => 10,
										'teeny'         => 1,
										'tinymce'       => 1,
										'quicktags'     => array(
											'id' => 'adsPc'.$key,
											'buttons' => 'strong,em,link,img,ul,ol,li'
										),
									);
									wp_editor($value['content'], 'adsPc'.$key, $args); ?>
								</div>
							<?php } ?>
						</div>
					</div>

					<div class="adsplacer-tabs" id="tab-2">
						<?php foreach ($mobile['defined'] as $key => $value) { ?>
							<div class="tab-area">
								<h3><?php echo esc_html($value['title']); ?></h3>
								<p><?php echo wp_kses_post($value['description']); ?></p>
								<?php
								$args = array(
									'wpautop' => 0,
									'media_buttons' => 1,
									'textarea_name' => $value['textarea_name'],
									'textarea_rows' => 10,
									'teeny'         => 1,
									'tinymce'       => 1,
									'quicktags'     => array(
										'id' => $key,
										'buttons' => 'strong,em,link,img,ul,ol,li'
									),
								);
								wp_editor($value['content'], $key, $args); ?>
							</div>
						<?php } ?>

						<div style="clear:both"></div>

						<div class="custom-ads-tabs">
							<ul>
								<?php foreach ($mobile['custom'] as $key => $value) { ?>
									<li><a href="#tab-mob-<?php echo esc_attr($key); ?>"><?php esc_html_e('Code ', 'adsplacer');?> <?php echo esc_attr($key); ?></a></li>
								<?php } ?>
							</ul>

							<?php foreach ($mobile['custom'] as $key => $value) { ?>
								<div class="custom-ads-tab-area" id="tab-mob-<?php echo esc_attr($key); ?>">
									<h3><?php echo esc_html($value['title']); ?></h3>
									<p><?php echo wp_kses_post($value['description']); ?></p>
									<?php
									$args = array(
										'wpautop' => 0,
										'media_buttons' => 1,
										'textarea_name' => 'mobile[ads-' . $key . ']',
										'textarea_rows' => 10,
										'teeny'         => 1,
										'tinymce'       => 1,
										'quicktags'     => array(
											'id' => 'adsMobile'.$key,
											'buttons' => 'strong,em,link,img,ul,ol,li'
										),
									);
									wp_editor($value['content'], 'adsMobile'.$key, $args); ?>
								</div>
							<?php } ?>
						</div>
					</div>
				</div>
				<p class="submit"><input type="submit" name="submit" id="submit" class="button button-primary" value="<?php esc_html_e('Save changes', 'adsplacer'); ?>"></p>
			</form>
		</div>
		<?php
	}

	public function get_content() {
		$this->get_settings();
		$ads = $this->ads;

		$settings = array(
			'pc' => array(
				'defined' => array(
					'beforeContent' => array(
						'title' => __('Before content', 'adsplacer'),
						'description' => __('Is shown before the main content of the article', 'adsplacer'),
						'textarea_name' => 'pc[before]',
						'content' => stripslashes($ads['pc']['before'])
					),
					'inContent' => array(
						'title' => __('In content', 'adsplacer'),
						'description' => __('Is shown exactly in the middle of the article', 'adsplacer'),
						'textarea_name' => 'pc[in]',
						'content' => stripslashes($ads['pc']['in'])
					),
					'afterContent' => array(
						'title' => __('After content', 'adsplacer'),
						'description' => __('Is shown directly after the content', 'adsplacer'),
						'textarea_name' => 'pc[after]',
						'content' => stripslashes($ads['pc']['after'])
					)
				),
				'custom' => array(
					'1' => array(
						'title' => __('Arbitrary advertising unit', 'adsplacer') . ' #1',
						'description' => __('Advertisement is shown in the arbitrary place of the site by means of a short-code', 'adsplacer') . ' <code class="adsplacer_code">[ads-pc-1]</code>',
						'content' => stripslashes($ads['pc']['custom']['ads-1'])
					),
					'2' => array(
						'title' => __('Arbitrary advertising unit', 'adsplacer') . ' #2',
						'description' => __('Advertisement is shown in the arbitrary place of the site by means of a short-code', 'adsplacer') . ' <code class="adsplacer_code">[ads-pc-2]</code>',
						'content' => stripslashes($ads['pc']['custom']['ads-2'])
					),
					'3' => array(
						'title' => __('Arbitrary advertising unit', 'adsplacer') . ' #3',
						'description' => __('Advertisement is shown in the arbitrary place of the site by means of a short-code', 'adsplacer') . ' <code class="adsplacer_code">[ads-pc-3]</code>',
						'content' => stripslashes($ads['pc']['custom']['ads-3'])
					),
					'4' => array(
						'title' => __('Arbitrary advertising unit', 'adsplacer') . ' #4',
						'description' => __('Advertisement is shown in the arbitrary place of the site by means of a short-code', 'adsplacer') . ' <code class="adsplacer_code">[ads-pc-4]</code>',
						'content' => stripslashes($ads['pc']['custom']['ads-4'])
					),
					'5' => array(
						'title' => __('Arbitrary advertising unit', 'adsplacer') . ' #5',
						'description' => __('Advertisement is shown in the arbitrary place of the site by means of a short-code', 'adsplacer') . ' <code class="adsplacer_code">[ads-pc-5]</code>',
						'content' => stripslashes($ads['pc']['custom']['ads-5'])
					),
				)
			),
			'mobile' => array(
				'defined' => array(
					'mobileBeforeContent' => array(
						'title' => __('Before content', 'adsplacer'),
						'description' => __('Is shown before the main content of the article', 'adsplacer'),
						'textarea_name' => 'mobile[before]',
						'content' => stripslashes($ads['mobile']['before'])
					),
					'mobileInContent' => array(
						'title' => __('In content', 'adsplacer'),
						'description' => __('Is shown exactly in the middle of the article', 'adsplacer'),
						'textarea_name' => 'mobile[in]',
						'content' => stripslashes($ads['mobile']['in'])
					),
					'mobileAfterContent' => array(
						'title' => __('After content', 'adsplacer'),
						'description' => __('Is shown directly after the content', 'adsplacer'),
						'textarea_name' => 'mobile[after]',
						'content' => stripslashes($ads['mobile']['after'])
					)
				),
				'custom' => array(
					'1' => array(
						'title' => __('Arbitrary advertising unit', 'adsplacer') . ' #1',
						'description' => __('Advertisement is shown in the arbitrary place of the site by means of a short-code', 'adsplacer') . ' <code class="adsplacer_code">[ads-mob-1]</code>',
						'content' => stripslashes($ads['mobile']['custom']['ads-1'])
					),
					'2' => array(
						'title' => __('Arbitrary advertising unit', 'adsplacer') . ' #2',
						'description' => __('Advertisement is shown in the arbitrary place of the site by means of a short-code', 'adsplacer') . ' <code class="adsplacer_code">[ads-mob-2]</code>',
						'content' => stripslashes($ads['mobile']['custom']['ads-2'])
					),
					'3' => array(
						'title' => __('Arbitrary advertising unit', 'adsplacer') . ' #3',
						'description' => __('Advertisement is shown in the arbitrary place of the site by means of a short-code', 'adsplacer') . ' <code class="adsplacer_code">[ads-mob-3]</code>',
						'content' => stripslashes($ads['mobile']['custom']['ads-3'])
					),
					'4' => array(
						'title' => __('Arbitrary advertising unit', 'adsplacer') . ' #4',
						'description' => __('Advertisement is shown in the arbitrary place of the site by means of a short-code', 'adsplacer') . ' <code class="adsplacer_code">[ads-mob-4]</code>',
						'content' => stripslashes($ads['mobile']['custom']['ads-4'])
					),
					'5' => array(
						'title' => __('Arbitrary advertising unit', 'adsplacer') . ' #5',
						'description' => __('Advertisement is shown in the arbitrary place of the site by means of a short-code', 'adsplacer') . ' <code class="adsplacer_code">[ads-mob-5]</code>',
						'content' => stripslashes($ads['mobile']['custom']['ads-5'])
					),
				)
			)
		);

		return $settings;
	}

	public function save_settings() {
		if (isset($_POST['pc'], $_POST['mobile'])) {
			if (!current_user_can('manage_options') || !current_user_can('unfiltered_html')) return false;
			if (!isset($_POST['adsplacer_settings_nonce']) || !is_string($_POST['adsplacer_settings_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['adsplacer_settings_nonce'])), 'adsplacer_save_settings')) return false;
			if (!is_array($_POST['pc']) || !is_array($_POST['mobile'])) return false;
			$insert = array();
			foreach (array('pc', 'mobile') as $device) {
				$insert[$device] = array('custom' => array());
				foreach (array('before', 'in', 'after', 'ads-1', 'ads-2', 'ads-3', 'ads-4', 'ads-5') as $field) {
					if (!isset($_POST[$device][$field]) || !is_string($_POST[$device][$field])) return false;
					// Preserve the legacy slashed option format used by existing installations.
					$value = wp_slash(trim(wp_unslash($_POST[$device][$field])));
					if (strpos($field, 'ads-') === 0) {
						$insert[$device]['custom'][$field] = $value;
					} else {
						$insert[$device][$field] = $value;
					}
				}
			}

			update_option('adsplacer_ads', $insert, true);
		}

		return true;
	}

	public function init_texdomain() {
		load_plugin_textdomain('adsplacer', false, dirname(plugin_basename(__FILE__)).'/languages/' );
	}

	public function activation() {

	}

	public function deactivation() {

	}

}

new AdsPlacer();

?>
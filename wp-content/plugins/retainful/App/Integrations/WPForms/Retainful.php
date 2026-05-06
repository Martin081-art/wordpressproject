<?php
/**
 * Retainful marketing provider for WPForms.
 *
 * Implements WPForms_Provider pattern (no OAuth, API key only).
 * API key is stored via WPForms Settings > Integrations or Retainful plugin.
 *
 * @since 1.0.0
 */

use RTFL\App\Integrations\WPForms\WPForms as RTFL_WPForms;
use RTFL\App\Integrations\Traits\IntegrationRequestHandler;
use RTFL\App\Helpers\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WPForms_Provider', false ) ) {
	return;
}

class RTFL_WPForms_Retainful extends WPForms_Provider {

	use IntegrationRequestHandler;

	/**
	 * Empty constructor to overload parent (like Constant Contact).
	 *
	 * @since 1.0.0
	 */
	public function __construct() {}

	/**
	 * Bootstrap provider.
	 *
	 * @since 1.0.0
	 */
	public function setup() {
		parent::__construct();
	}

	/**
	 * Initialize provider metadata.
	 *
	 * @since 1.0.0
	 */
	public function init() {
		$this->version  = defined( 'RTFL_VERSION' ) ? RTFL_VERSION : '1.0.0';
		$this->name     = 'Retainful';
		$this->slug     = 'retainful';
		$this->priority = 14;
		$this->icon     = defined( 'RTFL_PLUGIN_URL' ) ? RTFL_PLUGIN_URL . 'App/Integrations/Icons/retainful.png' : '';

		// When API key exists in plugin, hide default "Add New Connection" screen and show list + field mapping directly.
		if ( is_admin() && ! empty( RTFL_WPForms::getApiKey() ) ) {
			add_filter(
				"wpforms_providers_provider_settings_formbuilder_display_content_default_screen_{$this->slug}",
				[ $this, 'hide_default_screen_when_api_key_ready' ],
				10,
				2
			);
		}
	}

	/**
	 * Hide default screen when API key is set; show connection block instead.
	 *
	 * @param string $content Default content.
	 * @return string
	 */
	public function hide_default_screen_when_api_key_ready( $content ) {
		return ! empty( RTFL_WPForms::getApiKey() ) ? '' : $content;
	}

	/**
	 * Hide "Add New Connection" button and add JS for list change + delete refresh.
	 *
	 * @return void
	 */
	public function builder_output_before() {
		if ( empty( RTFL_WPForms::getApiKey() ) ) {
			return;
		}
		echo '<style>.wpforms-panel-content-section-retainful .wpforms-provider-connections-add { display: none !important; }</style>';
		?>
		<script>
		(function() {
			// When Save is clicked while on Retainful section, reload after save so field mapping shows.
			document.addEventListener('click', function(e) {
				var saveBtn = e.target && e.target.closest ? e.target.closest('#wpforms-save, .wpforms-btn-save, .wpforms-save, button[title*="Save"]') : null;
				if (!saveBtn) return;
				if (window.location.href.indexOf('section=retainful') === -1) return;
				setTimeout(function() { location.reload(); }, 3000);
			});
		})();
		</script>
		<?php
	}

	/**
	 * Process and submit entry to Retainful.
	 *
	 * @since 1.0.0
	 *
	 * @param array $fields    List of fields with their data and settings.
	 * @param array $entry     Submitted entry values.
	 * @param array $form_data Form data and settings.
	 * @param int   $entry_id  Saved entry ID.
	 */
	public function process_entry( $fields, $entry, $form_data, $entry_id = 0 ) {
		if ( empty( $form_data['providers'][ $this->slug ] ) ) {
			return;
		}

		foreach ( $form_data['providers'][ $this->slug ] as $connection ) {
			$account_id = $connection['account_id'] ?? 'default';
			$api_key    = $this->get_api_key_for_account( $account_id );
			if ( empty( $api_key ) ) {
				continue;
			}
			if ( empty( $connection['fields']['email'] ) || empty( $connection['list_id'] ) ) {
				continue;
			}

			$pass = $this->process_conditionals( $fields, $entry, $form_data, $connection );
			if ( ! $pass ) {
				continue;
			}

			$email_parts = explode( '.', $connection['fields']['email'] );
			$email_id   = (int) $email_parts[0];
			$email      = isset( $fields[ $email_id ]['value'] ) ? sanitize_email( $fields[ $email_id ]['value'] ) : '';

			if ( empty( $email ) || ! is_email( $email ) ) {
				continue;
			}

			$contact = [
				'email' => $email,
			];

			foreach ( $connection['fields'] as $tag => $map_value ) {
				if ( $tag === 'email' ) {
					continue;
				}

				$rtfl_key = $this->get_retainful_field_key( $tag );
				if ( ! $rtfl_key ) {
					continue;
				}

				if ( $tag === 'metadata' ) {
					$meta_arr = is_array( $map_value ) ? $map_value : ( is_string( $map_value ) ? json_decode( $map_value, true ) : [] );
					$meta_arr = is_array( $meta_arr ) ? array_slice( $meta_arr, 0, self::METADATA_MAX_FIELDS ) : [];
					$custom_props = $this->build_metadata_from_mapping( $fields, $form_data, $meta_arr );
					if ( ! empty( $custom_props ) ) {
						$contact['custom_properties'] = $custom_props;
					}
					continue;
				}

				if ( $tag === 'email_opt_in' || $tag === 'phone_opt_in' ) {
					$contact[ $rtfl_key ] = $this->resolve_opt_in( $map_value, $fields );
					continue;
				}

				if ( empty( $map_value ) ) {
					continue;
				}

				$parts = explode( '.', $map_value );
				$id    = isset( $parts[0] ) ? (int) $parts[0] : -1;
				$key   = isset( $parts[1] ) ? $parts[1] : 'value';

				if ( $id < 0 || ! isset( $fields[ $id ] ) ) {
					continue;
				}

				$value = isset( $fields[ $id ][ $key ] ) ? $fields[ $id ][ $key ] : '';
				if ( $value === '' && isset( $fields[ $id ]['value'] ) ) {
					$value = is_array( $fields[ $id ]['value'] ) ? ( $fields[ $id ]['value'][ $key ] ?? '' ) : $fields[ $id ]['value'];
				}
				$value = is_array( $value ) ? implode( ' ', $value ) : (string) $value;

				$contact[ $rtfl_key ] = sanitize_text_field( $value );
			}

			$result = self::addToList( $connection['list_id'], $api_key, $contact );
			if ( ! empty( $result['error'] ) ) {
				Settings::logMessage( 'WPForms Retainful: ' . ( $result['message'] ?? 'Unknown error' ), 'wpforms_retainful_submit' );
			}
		}
	}

	/**
	 * Map provider field tag to Retainful API key.
	 *
	 * @param string $tag Provider field tag.
	 * @return string|null Retainful field key or null.
	 */
	/**
	 * Resolve opt-in to SUBSCRIBED or UNSUBSCRIBED.
	 *
	 * @param string $map_value Mapping value (__default_yes__, __default_no__, or field id.key.type).
	 * @param array  $fields    Form fields.
	 * @return string
	 */
	protected function resolve_opt_in( $map_value, $fields ) {
		if ( $map_value === self::OPT_IN_DEFAULT_YES ) {
			return 'SUBSCRIBED';
		}
		if ( $map_value === self::OPT_IN_DEFAULT_NO || empty( $map_value ) ) {
			return 'UNSUBSCRIBED';
		}
		$parts = explode( '.', $map_value );
		$id    = isset( $parts[0] ) ? (int) $parts[0] : 0;
		$key   = isset( $parts[1] ) ? $parts[1] : 'value';
		if ( $id <= 0 || ! isset( $fields[ $id ] ) ) {
			return 'UNSUBSCRIBED';
		}
		$value = isset( $fields[ $id ][ $key ] ) ? $fields[ $id ][ $key ] : '';
		if ( $value === '' && isset( $fields[ $id ]['value'] ) ) {
			$value = is_array( $fields[ $id ]['value'] ) ? ( $fields[ $id ]['value'][ $key ] ?? '' ) : $fields[ $id ]['value'];
		}
		return ! empty( $value ) ? 'SUBSCRIBED' : 'UNSUBSCRIBED';
	}

	/**
	 * Build metadata array from field mapping.
	 *
	 * @param array $fields     Form fields.
	 * @param array $form_data  Form data.
	 * @param array $map_values Array of "id.key.type" strings.
	 * @return array
	 */
	protected function build_metadata_from_mapping( $fields, $form_data, $map_values ) {
		$metadata   = [];
		$form_flds  = $form_data['fields'] ?? [];
		foreach ( $map_values as $map_value ) {
			$map_value = (string) $map_value;
			if ( strpos( $map_value, '.' ) === false ) {
				continue;
			}
			$parts    = explode( '.', $map_value );
			$id       = isset( $parts[0] ) ? (int) $parts[0] : 0;
			$key      = isset( $parts[1] ) ? $parts[1] : 'value';
			if ( $id <= 0 || ! isset( $fields[ $id ] ) ) {
				continue;
			}
			$value = isset( $fields[ $id ][ $key ] ) ? $fields[ $id ][ $key ] : '';
			if ( $value === '' && isset( $fields[ $id ]['value'] ) ) {
				$value = is_array( $fields[ $id ]['value'] ) ? ( $fields[ $id ]['value'][ $key ] ?? '' ) : $fields[ $id ]['value'];
			}
			$value = is_array( $value ) ? implode( ' ', $value ) : (string) $value;
			if ( $value === '' ) {
				continue;
			}
			$form_fld = $form_flds[ $id ] ?? [];
			$label    = isset( $form_fld['label'] ) ? $form_fld['label'] : 'field_' . $id;
			$meta_key = sanitize_key( str_replace( [ ' ', '-', '.' ], '_', $label ) );
			if ( $meta_key === '' ) {
				$meta_key = 'field_' . $id;
			}
			$metadata[ $meta_key ] = sanitize_text_field( $value );
		}
		return $metadata;
	}

	protected function get_retainful_field_key( $tag ) {
		$map = [
			'email'        => 'email',
			'first_name'   => 'first_name',
			'last_name'    => 'last_name',
			'phone'        => 'phone',
			'dob'          => 'dob',
			'gender'       => 'gender',
			'country'      => 'country',
			'state'        => 'state',
			'city'         => 'city',
			'postal_code'  => 'postal_code',
			// Retainful API uses address1/address2, but keep underscore aliases for backwards compatibility.
			'address1'     => 'address1',
			'address2'     => 'address2',
			'address_1'    => 'address1',
			'address_2'    => 'address2',
			'email_opt_in' => 'email_opt_in',
			'phone_opt_in' => 'phone_opt_in',
			'metadata'     => 'metadata',
		];
		return $map[ $tag ] ?? null;
	}

	/************************************************************************
	 * API methods
	 ************************************************************************/

	/**
	 * Authenticate with API key (no OAuth).
	 *
	 * @param array  $data    Form data (api_key, label).
	 * @param string $form_id Form ID.
	 * @return string|WP_Error Account ID or error.
	 */
	public function api_auth( $data = [], $form_id = '' ) {
		$api_key = isset( $data['api_key'] ) ? sanitize_text_field( $data['api_key'] ) : '';
		$label   = isset( $data['label'] ) ? sanitize_text_field( $data['label'] ) : '';

		if ( empty( $api_key ) ) {
			return $this->error( __( 'API Key is required.', 'retainful' ) );
		}

		if ( empty( $label ) ) {
			return $this->error( __( 'Account nickname is required.', 'retainful' ) );
		}

		$lists = $this->fetch_lists( $api_key );
		if ( is_wp_error( $lists ) ) {
			return $lists;
		}

		$id = 'retainful_' . uniqid();
		if ( function_exists( 'wpforms_update_providers_options' ) ) {
			wpforms_update_providers_options(
				$this->slug,
				[
					'api_key' => $api_key,
					'label'   => $label,
					'date'    => time(),
				],
				$id
			);
		} else {
			$providers = get_option( 'wpforms_providers', [] );
			$providers = is_array( $providers ) ? $providers : [];
			if ( ! isset( $providers[ $this->slug ] ) ) {
				$providers[ $this->slug ] = [];
			}
			$providers[ $this->slug ][ $id ] = [
				'api_key' => $api_key,
				'label'   => $label,
				'date'    => time(),
			];
			update_option( 'wpforms_providers', $providers );
		}

		return $id;
	}

	/**
	 * Establish connection (load API key from account).
	 *
	 * @param string $account_id Account ID.
	 * @return mixed
	 */
	public function api_connect( $account_id ) {
		if ( ! empty( $this->api[ $account_id ] ) ) {
			return $this->api[ $account_id ];
		}

		$providers = wpforms_get_providers_options();
		if ( ! empty( $providers[ $this->slug ][ $account_id ] ) ) {
			$this->api[ $account_id ] = true;
			return true;
		}

		return $this->error( __( 'Account not found.', 'retainful' ) );
	}

	/**
	 * Retrieve Retainful contact lists.
	 *
	 * @param string $connection_id Connection ID.
	 * @param string $account_id    Account ID.
	 * @return array|WP_Error
	 */
	public function api_lists( $connection_id = '', $account_id = '' ) {
		$api_key = $this->get_api_key_for_account( $account_id );
		if ( empty( $api_key ) ) {
			return $this->error( __( 'API key not available.', 'retainful' ) );
		}

		return $this->fetch_lists( $api_key );
	}

	/** Special values for opt-in mapping. */
	const OPT_IN_DEFAULT_YES = '__default_yes__';
	const OPT_IN_DEFAULT_NO  = '__default_no__';

	/** Max metadata fields. */
	const METADATA_MAX_FIELDS = 5;

	/**
	 * Retrieve provider account list fields.
	 *
	 * @param string $connection_id Connection ID.
	 * @param string $account_id    Account ID.
	 * @param string $list_id       List ID.
	 * @return array
	 */
	public function api_fields( $connection_id = '', $account_id = '', $list_id = '' ) {
		return [
			[
				'name'       => 'Email',
				'field_type' => 'email',
				'req'        => '1',
				'tag'        => 'email',
			],
			[
				'name'       => 'First Name',
				'field_type' => 'text',
				'tag'        => 'first_name',
			],
			[
				'name'       => 'Last Name',
				'field_type' => 'text',
				'tag'        => 'last_name',
			],
			[
				'name'       => 'Phone',
				'field_type' => 'text',
				'tag'        => 'phone',
			],
			[
				'name'       => 'Date of Birth',
				'field_type' => 'text',
				'tag'        => 'dob',
			],
			[
				'name'       => 'Gender',
				'field_type' => 'text',
				'tag'        => 'gender',
			],
			[
				'name'       => 'Country',
				'field_type' => 'text',
				'tag'        => 'country',
			],
			[
				'name'       => 'State',
				'field_type' => 'text',
				'tag'        => 'state',
			],
			[
				'name'       => 'City',
				'field_type' => 'text',
				'tag'        => 'city',
			],
			[
				'name'       => 'Postal Code',
				'field_type' => 'text',
				'tag'        => 'postal_code',
			],
			[
				'name' => 'Address 1',
				'field_type' => 'text',
				'tag' => 'address1',
			],
			[
				'name' => 'Address 2',
				'field_type' => 'text',
				'tag' => 'address2',
			],
			[
				'name'        => 'Email Opt-in',
				'field_type'  => 'optin',
				'tag'         => 'email_opt_in',
			],
			[
				'name'        => 'Phone Opt-in',
				'field_type'  => 'optin',
				'tag'         => 'phone_opt_in',
			],
			[
				'name'        => 'Custom Properties',
				'field_type'  => 'metadata',
				'tag'         => 'metadata',
				'is_multiple' => true,
			],
		];
	}

	/**
	 * Get API key from Retainful integration or plugin settings.
	 *
	 * @return string
	 */
	protected function get_api_key() {
		return RTFL_WPForms::getApiKey();
	}

	/**
	 * Get API key for a specific account (from wpforms_providers)
	 *
	 * @param string $account_id Account ID.
	 * @return string
	 */
	protected function get_api_key_for_account( $account_id ) {
		if ( empty( $account_id ) ) {
			return $this->get_api_key();
		}

		$providers = function_exists( 'wpforms_get_providers_options' ) ? wpforms_get_providers_options() : get_option( 'wpforms_providers', [] );
		if ( ! empty( $providers[ $this->slug ][ $account_id ]['api_key'] ) ) {
			return $providers[ $this->slug ][ $account_id ]['api_key'];
		}

		return $this->get_api_key();
	}

	/**
	 * Fetch lists from Retainful API.
	 *
	 * @param string $api_key API key.
	 * @return array|WP_Error
	 */
	protected function fetch_lists( $api_key ) {
		$response = self::getList( $api_key );

		if ( ! is_array( $response ) || ! empty( $response['error'] ) ) {
			return $this->error( $response['message'] ?? __( 'Could not retrieve lists.', 'retainful' ) );
		}

		$lists = [];
		$items = $response['data'] ?? [];

		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$uuid = $item['id'] ?? '';
			$name = $item['attributes']['name'] ?? '';
			if ( $uuid !== '' ) {
				$lists[] = [
					'id'   => $uuid,
					'name' => $name !== '' ? $name : $uuid,
				];
			}
		}

		return $lists;
	}

	/*************************************************************************
	 * Output methods
	 *************************************************************************/

	/**
	 * Provider account authorize fields HTML (API key in builder).
	 *
	 * @return string
	 */
	public function output_auth() {
		return '';
		/*$providers = function_exists( 'wpforms_get_providers_options' ) ? wpforms_get_providers_options() : get_option( 'wpforms_providers', [] );
		$class    = ! empty( $providers[ $this->slug ] ) ? 'hidden' : '';

		ob_start();
		?>
		<div class="wpforms-provider-account-add <?php echo esc_attr( $class ); ?> wpforms-connection-block">
			<h4><?php esc_html_e( 'Add New Account', 'retainful' ); ?></h4>
			<p>
				<?php esc_html_e( 'Enter your Retainful API key to connect. You can find it in Retainful Settings > Integrations.', 'retainful' ); ?>
			</p>
			<?php
			printf(
				'<input type="password" data-name="api_key" placeholder="%s *" class="wpforms-required">',
				esc_attr__( 'API Key', 'retainful' )
			);
			printf(
				'<input type="text" data-name="label" placeholder="%s *" class="wpforms-required">',
				esc_attr__( 'Account Nickname', 'retainful' )
			);
			printf(
				'<button data-provider="%s">%s</button>',
				esc_attr( $this->slug ),
				esc_html__( 'Connect', 'retainful' )
			);
			?>
		</div>
		<?php
		return ob_get_clean();*/
	}

	/**
	 * No groups for Retainful.
	 *
	 * @return string
	 */
	public function output_groups( $connection_id = '', $connection = [] ) {
		return '';
	}

	/**
	 * Hide conditional logic for Retainful.
	 *
	 * @param string $connection_id Connection ID.
	 * @param array  $connection    Connection data.
	 * @param mixed  $form          Form data.
	 * @return string
	 */
	public function output_conditionals( $connection_id = '', $connection = [], $form = '' ) {
		return '';
	}

	/**
	 * Override output_fields to add opt-in (Default Yes/No) and metadata multi-select.
	 *
	 * @param string $connection_id Connection ID.
	 * @param array  $connection    Connection data.
	 * @param mixed  $form          Form id or form data.
	 * @return string|WP_Error
	 */
	public function output_fields( $connection_id = '', $connection = [], $form = '' ) {
		if ( empty( $connection_id ) || empty( $connection['account_id'] ) || empty( $connection['list_id'] ) ) {
			return '';
		}

		// Resolve current form: from param, POST (AJAX), or builder form_data.
		$form_to_use = $form;
		
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce already verified by WPForms core.
		$post_form_id = isset( $_POST['form_id'] ) ? absint( wp_unslash( $_POST['form_id'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce already verified by WPForms core.
		$post_id = isset( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce already verified by WPForms core.
		$get_form_id = isset( $_GET['form_id'] ) ? absint( wp_unslash( $_GET['form_id'] ) ) : '';
		
		if ( empty( $form_to_use ) && ! empty( $post_form_id ) ) {
			$form_to_use = $post_form_id;
		}
		
		if ( empty( $form_to_use ) && ! empty( $post_id ) ) {
			$form_to_use = $post_id;
		}
		if ( empty( $form_to_use ) && ! empty( $this->form_data['id'] ) ) {
			$form_to_use = $this->form_data['id'];
		}
		
		if ( empty( $form_to_use ) && ! empty( $get_form_id ) ) {
			$form_to_use = $get_form_id;
		}
		if ( empty( $form_to_use ) ) {
			return '';
		}

		$provider_fields = $this->api_fields( $connection_id, $connection['account_id'], $connection['list_id'] );
		$form_fields     = $this->get_form_fields( $form_to_use );

		if ( is_wp_error( $provider_fields ) ) {
			return $provider_fields;
		}

		$output = '<div class="wpforms-provider-fields wpforms-connection-block">';
		$output .= sprintf( '<h4>%s</h4>', esc_html__( 'List Fields', 'retainful' ) );
		$output .= '<table><thead><tr><th>' . esc_html__( 'List Fields', 'retainful' ) . '</th><th>' . esc_html__( 'Available Form Fields', 'retainful' ) . '</th></thead><tbody>';

		foreach ( $provider_fields as $provider_field ) {
			$tag   = $provider_field['tag'];
			$name  = $provider_field['name'];
			$req   = ! empty( $provider_field['req'] ) && (int) $provider_field['req'] === 1 ? ' <span class="required">*</span>' : '';
			$output .= '<tr><td>' . esc_html( $name ) . $req . '</td><td>';

			if ( $provider_field['field_type'] === 'optin' ) {
				$current = $connection['fields'][ $tag ] ?? self::OPT_IN_DEFAULT_NO;
				$options = [
					''                       => __( '— Select —', 'retainful' ),
					self::OPT_IN_DEFAULT_NO  => __( 'Default No', 'retainful' ),
					self::OPT_IN_DEFAULT_YES => __( 'Default Yes', 'retainful' ),
				];
				$form_opts = $this->get_form_field_select( $form_fields, 'text' );
				foreach ( $form_opts as $opt ) {
					$val = sprintf( '%d.%s.%s', $opt['id'], $opt['key'], $opt['provider_type'] );
					$options[ $val ] = $opt['label'];
				}
				$output .= sprintf( '<select name="providers[%s][%s][fields][%s]">', esc_attr( $this->slug ), esc_attr( $connection_id ), esc_attr( $tag ) );
				foreach ( $options as $val => $label ) {
					$output .= sprintf( '<option value="%s" %s>%s</option>', esc_attr( $val ), selected( $current, $val, false ), esc_html( $label ) );
				}
				$output .= '</select>';
			} elseif ( ! empty( $provider_field['is_multiple'] ) && $tag === 'metadata' ) {
				$saved   = isset( $connection['fields'][ $tag ] ) ? $connection['fields'][ $tag ] : [];
				$saved   = is_array( $saved ) ? $saved : ( is_string( $saved ) ? json_decode( $saved, true ) : [] );
				$saved   = is_array( $saved ) ? array_slice( $saved, 0, self::METADATA_MAX_FIELDS ) : [];
				$form_opts = $this->get_form_field_select( $form_fields, 'text' );
				$meta_opts = [ '' => __( '— None —', 'retainful' ) ];
				foreach ( $form_opts as $opt ) {
					$val = sprintf( '%d.%s.%s', $opt['id'], $opt['key'], $opt['provider_type'] );
					$meta_opts[ $val ] = $opt['label'];
				}
				$hid_name = sprintf( 'providers[%s][%s][fields][%s]', $this->slug, $connection_id, $tag );
				$output .= '<input type="hidden" name="' . esc_attr( $hid_name ) . '" value="' . esc_attr( wp_json_encode( $saved ) ) . '" data-rtfl-meta>';
				$output .= '<select multiple data-rtfl-metadata data-max="' . self::METADATA_MAX_FIELDS . '" style="min-height:80px;max-width:100%;">';
				foreach ( $meta_opts as $val => $label ) {
					$sel = in_array( $val, $saved, true ) ? ' selected' : '';
					$output .= sprintf( '<option value="%s"%s>%s</option>', esc_attr( $val ), $sel, esc_html( $label ) );
				}
				$output .= '</select>';
				/* translators: %d: Maximum number of metadata fields allowed. */
				$output .= '<p class="description">' . sprintf( esc_html__( 'Select up to %d fields.', 'retainful' ), self::METADATA_MAX_FIELDS ) . '</p>';
			} else {
				$options = $this->get_form_field_select( $form_fields, $provider_field['field_type'] );
				$current = $connection['fields'][ $tag ] ?? '';
				$output .= sprintf( '<select name="providers[%s][%s][fields][%s]">', $this->slug, $connection_id, esc_attr( $tag ) );
				$output .= '<option value="">' . esc_html__( '— Select —', 'retainful' ) . '</option>';
				foreach ( $options as $option ) {
					$value   = sprintf( '%d.%s.%s', $option['id'], $option['key'], $option['provider_type'] );
					$output .= sprintf( '<option value="%s" %s>%s</option>', esc_attr( $value ), selected( $current, $value, false ), esc_html( $option['label'] ) );
				}
				$output .= '</select>';
			}

			$output .= '</td></tr>';
		}

		$output .= '</tbody></table></div>';

		$output .= $this->metadata_multiselect_script( $connection_id );

		return $output;
	}

	/**
	 * Script to sync metadata multi-select with hidden input.
	 *
	 * @param string $connection_id Connection ID.
	 * @return string
	 */
	protected function metadata_multiselect_script( $connection_id ) {
		ob_start();
		?>
		<script>
		(function() {
			var sel = document.querySelector('.wpforms-provider-connection[data-connection_id="<?php echo esc_js( $connection_id ); ?>"] select[data-rtfl-metadata]');
			var hid = document.querySelector('.wpforms-provider-connection[data-connection_id="<?php echo esc_js( $connection_id ); ?>"] input[data-rtfl-meta]');
			if (!sel || !hid) return;
			var max = parseInt(sel.getAttribute('data-max') || '5', 10);
			function sync() {
				var vals = [];
				for (var i = 0; i < sel.options.length; i++) {
					if (sel.options[i].selected) vals.push(sel.options[i].value);
				}
				if (vals.length > max) vals = vals.slice(-max);
				hid.value = JSON.stringify(vals);
			}
			sel.addEventListener('change', function() {
				var cnt = 0;
				for (var j = 0; j < sel.options.length; j++) if (sel.options[j].selected) cnt++;
				if (cnt > max) {
					for (var k = 0; k < sel.options.length && cnt > max; k++) {
						if (sel.options[k].selected) { sel.options[k].selected = false; cnt--; }
					}
				}
				sync();
			});
			sync();
		})();
		</script>
		<?php
		return ob_get_clean();
	}

	/**
	 * When using plugin API key only, hide account selector and show list + fields directly.
	 *
	 * @param string $connection_id Connection ID.
	 * @param array  $connection    Connection data.
	 * @return string
	 */
	public function output_accounts( $connection_id = '', $connection = [] ) {
		$api_key = RTFL_WPForms::getApiKey();
		$providers = function_exists( 'wpforms_get_providers_options' ) ? wpforms_get_providers_options() : get_option( 'wpforms_providers', [] );
		$has_only_default = ! empty( $api_key ) && ! empty( $providers[ $this->slug ]['default'] ) && count( $providers[ $this->slug ] ) === 1;

		if ( $has_only_default && ! empty( $connection_id ) ) {
			return sprintf(
				'<input type="hidden" name="providers[%s][%s][account_id]" value="default">',
				esc_attr( $this->slug ),
				esc_attr( $connection_id )
			);
		}
		return sprintf(
			'<input type="hidden" name="providers[%s][%s][account_id]" value="default">',
			esc_attr( $this->slug ),
			esc_attr( $connection_id )
		);

		//return parent::output_accounts( $connection_id, $connection );
	}

	/**
	 * Display sidebar only when we have accounts or API key from plugin.
	 *
	 * @return void
	 */
	public function builder_sidebar() {
		$providers = function_exists( 'wpforms_get_providers_options' ) ? wpforms_get_providers_options() : get_option( 'wpforms_providers', [] );
		$has_key   = ! empty( RTFL_WPForms::getApiKey() );

		if ( empty( $providers[ $this->slug ] ) && ! $has_key ) {
			return;
		}

		parent::builder_sidebar();
	}

	/**
	 * Override builder content: when API key exists, show list + field mapping directly
	 * without requiring "Add New Connection".
	 *
	 * @return void
	 */
	public function builder_content() {
		$form_data = $this->form_data;
		$providers = function_exists( 'wpforms_get_providers_options' ) ? wpforms_get_providers_options() : get_option( 'wpforms_providers', [] );
		$api_key   = RTFL_WPForms::getApiKey();

		// Ensure default account exists when plugin has API key.
		if ( ! empty( $api_key ) && empty( $providers[ $this->slug ] ) ) {
			$this->inject_default_account();
			$providers = function_exists( 'wpforms_get_providers_options' ) ? wpforms_get_providers_options() : get_option( 'wpforms_providers', [] );
		}

		// When API key exists but form has no connections, output a connection block so user sees list + field mapping.
		if ( ! empty( $api_key ) && empty( $form_data['providers'][ $this->slug ] ) ) {
			$connection_id = 'connection_default';
			$connection    = [
				'connection_name' => 'Retainful',
				'account_id'      => 'default',
			];
			echo $this->output_connection( $connection_id, $connection, $form_data ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			return;
		}

		// Standard flow: output saved connections.
		if ( ! empty( $form_data['providers'][ $this->slug ] ) && ! empty( $providers[ $this->slug ] ) ) {
			foreach ( $form_data['providers'][ $this->slug ] as $connection_id => $connection ) {
				$account_id = $connection['account_id'] ?? 'default';
				if ( isset( $providers[ $this->slug ][ $account_id ] ) || ! empty( $api_key ) ) {
					echo $this->output_connection( $connection_id, $connection, $form_data ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				}
			}
		}
	}

	/**
	 * Inject default account when plugin has API key but no WPForms accounts.
	 *
	 * @return void
	 */
	protected function inject_default_account() {
		$providers = get_option( 'wpforms_providers', [] );
		if ( ! is_array( $providers ) ) {
			$providers = [];
		}
		if ( empty( $providers[ $this->slug ]['default'] ) ) {
			$providers[ $this->slug ]['default'] = [
				'api_key' => RTFL_WPForms::getApiKey(),
				'label'   => __( 'Retainful (from plugin)', 'retainful' ),
				'date'    => time(),
			];
			update_option( 'wpforms_providers', $providers );
		}
	}

	/*************************************************************************
	 * Integrations tab
	 *************************************************************************/

	/**
	 * Form fields for adding account in Settings.
	 *
	 * @return void
	 */
	public function integrations_tab_new_form() {
		?>
		<p>
			<?php esc_html_e( 'Enter your Retainful API key. You can find it in Retainful Settings > Integrations.', 'retainful' ); ?>
		</p>
		<?php
		printf(
			'<input type="password" name="api_key" placeholder="%s *" class="wpforms-required">',
			esc_attr__( 'API Key', 'retainful' )
		);
		printf(
			'<input type="text" name="label" placeholder="%s *" class="wpforms-required">',
			esc_attr__( 'Account Nickname', 'retainful' )
		);
	}

	/**
	 * Validate before adding account.
	 *
	 * @return void
	 */
	public function integrations_tab_add() {
		if ( ! isset( $_POST['provider'] ) || $_POST['provider'] !== $this->slug ) { // phpcs:ignore
			return;
		}

		check_ajax_referer( 'wpforms-admin', 'nonce' );

		if ( ! wpforms_current_user_can() ) {
			wp_send_json_error( [ 'error' => esc_html__( 'You do not have permission', 'retainful' ) ] );
		}

		$data = isset( $_POST['data'] ) ? wp_parse_args( wp_unslash( $_POST['data'] ) ) : []; // phpcs:ignore
		if ( empty( $data['api_key'] ) ) {
			wp_send_json_error( [ 'error_msg' => __( 'API Key is required.', 'retainful' ) ] );
		}
		if ( empty( $data['label'] ) ) {
			wp_send_json_error( [ 'error_msg' => __( 'Account nickname is required.', 'retainful' ) ] );
		}

		parent::integrations_tab_add();
	}
}

( new RTFL_WPForms_Retainful() )->setup();

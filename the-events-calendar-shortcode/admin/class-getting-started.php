<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class TECS_Getting_Started {
    const SLUG = 'the-events-calendar-shortcode-getting-started';

    /**
     * Option set on activation and deleted once the event list first renders, or when
     * the reminder notice is dismissed. While it is set, the reminder notice shows.
     *
     * @since 4.2.0
     */
    const PENDING_OPTION = 'tecs_getting_started_pending';

    /**
     * Whether the welcome page preview is rendering, so it does not count as the first use.
     *
     * @since 4.2.0
     *
     * @var bool
     */
    private $previewing = false;

    public function __construct() {
        register_activation_hook( TECS_CORE_PLUGIN_FILE, [ $this, 'maybe_set_redirect' ] );

        add_action( 'plugins_loaded', [ $this, 'hooks' ] );
        add_filter( 'ecs_shortcode_atts', [ $this, 'mark_used' ] );
    }

    public function hooks() {
        if ( wp_doing_cron() ) {
            return;
        }

        if ( ! current_user_can( tecs_get_capability() ) ) {
            return;
        }

        add_action( 'wp_ajax_tecs_getting_started_preview', [ $this, 'ajax_preview' ] );

        if ( wp_doing_ajax() ) {
            return;
        }

        add_action( 'admin_menu', [ $this, 'register' ] );
        add_action( 'admin_head', [ $this, 'hide_menu' ] );
        add_action( 'admin_init', [ $this, 'redirect' ], 9999 );
        add_action( 'admin_init', [ $this, 'maybe_dismiss_notice' ] );
        add_action( 'admin_notices', [ $this, 'show_notice' ] );
        add_action( 'plugins_loaded', [ $this, 'maybe_hide_tec_install_notice' ], 9999 );
    }

    function is_tec_installed() {
        return class_exists( 'Tribe__Events__Main' ) and defined( 'Tribe__Events__Main::VERSION' );
    }

    function maybe_hide_tec_install_notice() {
        global $events_calendar_shortcode;
        if ( ! $this->is_tec_installed() ) {
            remove_action( 'admin_notices', [ $events_calendar_shortcode, 'show_tec_not_installed_message' ] );
        }
    }

    function maybe_set_redirect() {
        if ( isset( $_GET['activate-multi'] ) || is_network_admin() ) {
            return;
        }

        set_transient( 'tecs_activation_redirect', true, 30 );

        // ecs_activation_date is saved on the first admin page load after activation, so it is set only
        // when the plugin has been active on this site before: a reactivation gets no reminder.
        if ( ! get_option( 'tecs_getting_started_done' ) && ! get_option( 'ecs_activation_date' ) ) {
            update_option( self::PENDING_OPTION, time() );
        }
    }

    /**
     * Ends onboarding the first time an event list renders anywhere: the block, a page
     * builder element or the shortcode, on the front end or in an editor preview.
     *
     * @since 4.2.0
     *
     * @param array $defaults Shortcode defaults, returned unchanged.
     * @return array
     */
    function mark_used( $defaults ) {
        if ( ! $this->previewing && get_option( self::PENDING_OPTION ) ) {
            $this->finish();
        }

        return $defaults;
    }

    /**
     * Hides the reminder notice for good.
     *
     * @since 4.2.0
     */
    function finish() {
        delete_option( self::PENDING_OPTION );
        update_option( 'tecs_getting_started_done', time(), false );
    }

    function register() {
        add_dashboard_page(
            esc_html__( 'Welcome to The Events Calendar Shortcode & Block', 'the-events-calendar-shortcode' ),
            esc_html__( 'Welcome to The Events Calendar Shortcode & Block', 'the-events-calendar-shortcode' ),
            tecs_get_capability(),
            self::SLUG,
            [ $this, 'render_page' ]
        );
    }

    function hide_menu() {
        remove_submenu_page( 'index.php', self::SLUG );
    }

    function redirect() {
        if ( ! get_transient( 'tecs_activation_redirect' ) ) {
            return;
        }

        delete_transient( 'tecs_activation_redirect' );

        if ( get_option( 'tecs_activation_redirect', false ) ) {
            return;
        }

        if ( isset( $_GET['activate-multi'] ) || is_network_admin() ) {
            return;
        }

        if ( defined( 'TECS_VERSION' ) ) {
            return;
        }

        wp_safe_redirect( admin_url( 'index.php?page=' . self::SLUG ) );
        exit;
    }

    /**
     * Ways to place the event list on this site, with the page builders that are active
     * first, then the block (when it is registered) and the shortcode.
     *
     * @since 4.2.0
     *
     * @return array[] Each with key, label, steps, image, edit_url, edit_label and guide_url.
     */
    static function get_builders() {
        $new_page = admin_url( 'post-new.php?post_type=page' );
        $guide = function( $path, $content ) {
            return 'https://eventcalendarnewsletter.com/' . $path . ( false === strpos( $path, '?' ) ? '?' : '&' ) . 'utm_source=plugin&utm_medium=link&utm_campaign=getting-started&utm_content=' . $content;
        };
        $available = wp_list_pluck( tecs_abilities_integrations(), 'available', 'name' );

        $builders = [];

        if ( ! empty( $available['elementor'] ) ) {
            $elementor_new = $new_page;
            if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->documents ) && method_exists( \Elementor\Plugin::$instance->documents, 'get_create_new_post_url' ) ) {
                $elementor_new = \Elementor\Plugin::$instance->documents->get_create_new_post_url( 'page' );
            }

            $builders[] = [
                'key' => 'elementor',
                'label' => 'Elementor',
                'steps' => [
                    __( 'Open a page in Elementor.', 'the-events-calendar-shortcode' ),
                    __( 'Search the widget panel for "The Events Calendar Shortcode & Block". It is also in the General section.', 'the-events-calendar-shortcode' ),
                    __( 'Drag the widget onto the page, choose which events and details to show, then publish.', 'the-events-calendar-shortcode' ),
                ],
                'image' => 'the-events-calendar-elementor-widget.png',
                'edit_url' => $elementor_new,
                'edit_label' => __( 'Create a page in Elementor', 'the-events-calendar-shortcode' ),
                'guide_url' => $guide( 'how-to-use-the-events-calendar-shortcode-with-elementor/', 'elementor' ),
            ];
        }

        if ( ! empty( $available['bricks'] ) ) {
            $builders[] = [
                'key' => 'bricks',
                'label' => 'Bricks',
                'steps' => [
                    __( 'Add a page, then click "Edit with Bricks".', 'the-events-calendar-shortcode' ),
                    __( 'Search the elements panel for "The Events Calendar Shortcode".', 'the-events-calendar-shortcode' ),
                    __( 'Drag the element onto the page, choose which events and details to show, then save.', 'the-events-calendar-shortcode' ),
                ],
                'image' => '',
                'edit_url' => $new_page,
                'edit_label' => __( 'Add a page', 'the-events-calendar-shortcode' ),
                'guide_url' => $guide( 'the-events-calendar-shortcode-with-bricks/', 'bricks' ),
            ];
        }

        if ( ! empty( $available['divi'] ) ) {
            $builders[] = [
                'key' => 'divi',
                'label' => 'Divi',
                'steps' => [
                    __( 'Add a page and open it in the Divi Builder.', 'the-events-calendar-shortcode' ),
                    __( 'Add a module and search for "The Events Calendar Shortcode & Block".', 'the-events-calendar-shortcode' ),
                    __( 'Choose which events and details to show in the module settings, then save.', 'the-events-calendar-shortcode' ),
                ],
                'image' => '',
                'edit_url' => $new_page,
                'edit_label' => __( 'Add a page', 'the-events-calendar-shortcode' ),
                'guide_url' => $guide( 'how-to-use-the-events-calendar-shortcode-block-with-divi/', 'divi' ),
            ];
        }

        if ( ! empty( $available['wpbakery'] ) ) {
            $builders[] = [
                'key' => 'wpbakery',
                'label' => 'WPBakery',
                'steps' => [
                    __( 'Add a page and open it in the WPBakery backend or frontend editor.', 'the-events-calendar-shortcode' ),
                    __( 'Click "Add Element" and pick "The Events Calendar Shortcode & Block" from the Content tab.', 'the-events-calendar-shortcode' ),
                    __( 'Choose which events and details to show, then save the element and update the page.', 'the-events-calendar-shortcode' ),
                ],
                'image' => '',
                'edit_url' => $new_page,
                'edit_label' => __( 'Add a page', 'the-events-calendar-shortcode' ),
                'guide_url' => $guide( 'how-to-use-the-events-calendar-shortcode-block-with-wpbakery/', 'wpbakery' ),
            ];
        }

        if ( ! empty( $available['block'] ) ) {
            $builders[] = [
                'key' => 'block',
                'label' => __( 'Block editor', 'the-events-calendar-shortcode' ),
                'steps' => [
                    __( 'Open a page or post in the block editor.', 'the-events-calendar-shortcode' ),
                    __( 'Click the + button and search for "The Events Calendar".', 'the-events-calendar-shortcode' ),
                    __( 'Select The Events Calendar Block, choose which events and details to show in the sidebar, then save.', 'the-events-calendar-shortcode' ),
                ],
                'image' => 'the-events-calendar-block.png',
                'edit_url' => $new_page,
                'edit_label' => __( 'Add a page', 'the-events-calendar-shortcode' ),
                'guide_url' => $guide( 'getting-started/', 'block' ),
            ];
        }

        $builders[] = [
            'key' => 'shortcode',
            'label' => __( 'Shortcode', 'the-events-calendar-shortcode' ),
            'steps' => [
                __( 'Build a shortcode with the options below and copy it.', 'the-events-calendar-shortcode' ),
                __( 'Paste it into a Shortcode block, a text widget, or any shortcode element of your page builder.', 'the-events-calendar-shortcode' ),
                __( 'Save, and the list of events shows on the page.', 'the-events-calendar-shortcode' ),
            ],
            'image' => '',
            'edit_url' => $new_page,
            'edit_label' => __( 'Add a page', 'the-events-calendar-shortcode' ),
            'guide_url' => $guide( 'events-calendar-shortcode-pro-options/?free=1', 'shortcode' ),
        ];

        return $builders;
    }

    /**
     * Number of upcoming events in The Events Calendar, or null when it is not active.
     *
     * @since 4.2.0
     *
     * @return int|null
     */
    function count_upcoming_events() {
        if ( ! function_exists( 'tribe_get_events' ) ) {
            return null;
        }

        return (int) tribe_get_events( [
            'eventDisplay' => 'list',
            'posts_per_page' => 1,
            'found_posts' => true,
        ] );
    }

    /**
     * Shows a reminder, after a new activation, until the event list is first used.
     *
     * @since 4.2.0
     */
    function show_notice() {
        if ( defined( 'TECS_VERSION' ) || ! get_option( self::PENDING_OPTION ) ) {
            return;
        }

        $screen = get_current_screen();
        if ( ! $screen || ( ! in_array( $screen->base, [ 'dashboard', 'plugins' ], true ) && 'tribe_events' !== $screen->post_type ) ) {
            return;
        }

        $builders = self::get_builders();
        $dismiss_url = wp_nonce_url( add_query_arg( 'tecs_dismiss_getting_started', '1' ), 'tecs_dismiss_getting_started' );
        ?>
        <div class="notice notice-info">
            <p>
                <strong><?php echo esc_html__( 'Ready to show your events on a page?', 'the-events-calendar-shortcode' ); ?></strong>
                <?php
                /* translators: %s: name of the editor or page builder, such as Block editor */
                echo esc_html( sprintf( __( 'See the three steps for %s.', 'the-events-calendar-shortcode' ), $builders[0]['label'] ) );
                ?>
            </p>
            <p>
                <a class="button button-primary" href="<?php echo esc_url( admin_url( 'index.php?page=' . self::SLUG ) ); ?>"><?php echo esc_html__( 'Show me how', 'the-events-calendar-shortcode' ); ?></a>
                <a class="button-link" style="margin-left: 8px;" href="<?php echo esc_url( $dismiss_url ); ?>"><?php echo esc_html__( 'Dismiss', 'the-events-calendar-shortcode' ); ?></a>
            </p>
        </div>
        <?php
    }

    /**
     * @since 4.2.0
     */
    function maybe_dismiss_notice() {
        if ( empty( $_GET['tecs_dismiss_getting_started'] ) || ! check_admin_referer( 'tecs_dismiss_getting_started' ) ) {
            return;
        }

        $this->finish();

        wp_safe_redirect( remove_query_arg( [ 'tecs_dismiss_getting_started', '_wpnonce' ] ) );
        exit;
    }

    /**
     * Renders the welcome page's shortcode preview.
     *
     * @since 4.2.0
     */
    function ajax_preview() {
        check_ajax_referer( 'tecs_getting_started_preview', 'nonce' );

        $atts = '';
        foreach ( [ 'limit', 'cat', 'venue', 'thumb', 'excerpt', 'past' ] as $key ) {
            if ( isset( $_POST[ $key ] ) && '' !== $_POST[ $key ] ) {
                $atts .= ' ' . $key . '="' . esc_attr( sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) ) . '"';
            }
        }

        $this->previewing = true;
        $html = do_shortcode( '[ecs-list-events' . $atts . ']' );
        $this->previewing = false;

        wp_send_json_success( [ 'html' => $html ] );
    }

    function render_page() {
        wp_enqueue_style( 'tecs-getting-started', plugins_url( 'static/css/admin.css', TECS_CORE_PLUGIN_FILE ), [], Events_Calendar_Shortcode::VERSION, 'all' );
        wp_enqueue_style( 'tecs-ecs-admin', plugins_url( 'static/css/ecs.css', TECS_CORE_PLUGIN_FILE ), [], Events_Calendar_Shortcode::VERSION, 'all' );
        wp_enqueue_script( 'tecs-getting-started', plugins_url( 'static/ecs-getting-started.js', TECS_CORE_PLUGIN_FILE ), [], Events_Calendar_Shortcode::VERSION, true );
        wp_localize_script( 'tecs-getting-started', 'tecsGettingStarted', [
            'ajaxUrl' => admin_url( 'admin-ajax.php' ),
            'nonce' => wp_create_nonce( 'tecs_getting_started_preview' ),
            'copied' => __( 'Copied', 'the-events-calendar-shortcode' ),
        ] );

        if ( ! $this->is_tec_installed() && current_user_can( 'activate_plugins' ) ) {
        ?>
            <div class="error"><p><?php echo sprintf( esc_html( __( 'To begin using %s, please install the latest version of %s%s%s and add an event.', 'the-events-calendar-shortcode' ) ), 'The Events Calendar Shortcode', '<a target="_blank" href="' . esc_url( admin_url( 'plugin-install.php?s=the+events+calendar&tab=search&type=term' ) ) . '" title="' . esc_attr( __( 'The Events Calendar', 'tribe-events-ical-importer' ) ) . '">', 'The Events Calendar', '</a>' ) ?></p></div>
        <?php
        }

        $tecs_builders = self::get_builders();
        $tecs_upcoming = $this->count_upcoming_events();
        $tecs_categories = taxonomy_exists( 'tribe_events_cat' ) ? get_terms( [ 'taxonomy' => 'tribe_events_cat', 'hide_empty' => false ] ) : [];
        if ( is_wp_error( $tecs_categories ) ) {
            $tecs_categories = [];
        }

        include TECS_CORE_PLUGIN_DIR . '/templates/getting-started.php';
    }
}

new TECS_Getting_Started();

<?php
/**
 * Gestion de la page d'administration et des réglages Locky
 */

if (!defined('ABSPATH')) {
    exit;
}

class Locky_Admin {

    public static function init() {
        add_action('admin_menu', [__CLASS__, 'add_admin_menu']);
        add_action('admin_init', [__CLASS__, 'register_locky_settings']);
        add_action('admin_init', [__CLASS__, 'handle_delete_reservation']);
        add_action('admin_init', [__CLASS__, 'handle_export_csv']);
        add_action('admin_init', [__CLASS__, 'handle_clear_lock_cache']);

        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_admin_assets']);
    }

    /**
     * Ajoute les menus Locky dans l'administration
     */
    public static function add_admin_menu() {
        // Menu Principal : Liste des réservations
        add_menu_page(
            'Réservations Locky',
            'Locky',
            'manage_options',
            'locky-reservations',
            [__CLASS__, 'render_admin_page'],
            'dashicons-unlock',
            26
        );

        // Sous-menu : Configuration
        add_submenu_page(
            'locky-reservations',
            'Configuration API Locky',
            'Réglages',
            'manage_options',
            'locky-settings',
            [__CLASS__, 'render_settings_page']
        );

        // Sous-menu : Statistiques
        add_submenu_page(
            'locky-reservations',
            'Statistiques Locky',
            'Statistiques',
            'manage_options',
            'locky-stats',
            [__CLASS__, 'render_stats_page']
        );
    }

    /**
     * Enregistre les paramètres dans la table wp_options via l'API Settings de WP
     */
    public static function register_locky_settings() {
        register_setting('locky_settings_group', 'lk_client_id');
        register_setting('locky_settings_group', 'lk_client_secret');
        register_setting('locky_settings_group', 'lk_username');
        register_setting('locky_settings_group', 'lk_password');
        register_setting('locky_settings_group', 'lk_smsfactor_token');
        register_setting('locky_settings_group', 'locky_door_code');
        // AJOUT : Enregistrement du template SMS pour le cron de départ
        register_setting('locky_settings_group', 'locky_sms_checkout_template');
        register_setting('locky_settings_group', 'locky_sender_name');
    }

    /**
     * Vide le cache transient des noms de cadenas
     */
    public static function handle_clear_lock_cache() {
        if (!isset($_GET['action']) || $_GET['action'] !== 'clear_lock_cache') return;
        if (!current_user_can('manage_options')) wp_die('Non autorisé.');
        if (!isset($_GET['_wpnonce']) || !wp_verify_nonce($_GET['_wpnonce'], 'clear_lock_cache')) wp_die('Action non autorisée.');

        delete_transient('lk_lock_names_map');

        wp_safe_redirect(admin_url('admin.php?page=locky-settings&cache_cleared=1'));
        exit;
    }

    /**
     * Rendu HTML de la page des réglages
     */
    public static function render_settings_page() {
        $clear_cache_url = wp_nonce_url(admin_url('admin.php?page=locky-settings&action=clear_lock_cache'), 'clear_lock_cache');
        ?>
        <div class="wrap">
            <h1>Configuration de l'API Locky / TTLock</h1>

            <?php if (isset($_GET['cache_cleared'])) : ?>
                <div class="notice notice-success is-dismissible"><p>Cache des noms de cadenas vidé avec succès.</p></div>
            <?php endif; ?>

            <p class="description">
                Pour que le plugin fonctionne correctement, vous devez renseigner vos identifiants TTLock et SMSFactor ci-dessous.<br>
                Ces informations sont stockées dans la base de données WordPress et ne sont pas exposées publiquement.
            </p>

            <hr class="wp-header-end">

            <form method="post" action="options.php" style="margin-top: 20px; max-width: 700px; background: #fff; padding: 20px; border: 1px solid #ccd0d4; border-radius: 4px;">
                <?php
                // Injecte les champs cachés requis par WordPress (Nonces, etc.)
                settings_fields('locky_settings_group');
                do_settings_sections('locky_settings_group');
                ?>

                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><label for="lk_client_id">Client ID</label></th>
                        <td>
                            <input type="text" id="lk_client_id" name="lk_client_id" value="<?php echo esc_attr(get_option('lk_client_id')); ?>" class="regular-text" autocomplete="off">
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="lk_client_secret">Client secret</label></th>
                        <td>
                            <input type="text" id="lk_client_secret" name="lk_client_secret" value="<?php echo esc_attr(get_option('lk_client_secret')); ?>" class="regular-text" autocomplete="off">
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="lk_username">Identifiant / Email TTLock</label></th>
                        <td>
                            <input type="email" id="lk_username" name="lk_username" value="<?php echo esc_attr(get_option('lk_username')); ?>" class="regular-text">
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="lk_password">Mot de passe TTLock</label></th>
                        <td>
                            <input type="password" id="lk_password" name="lk_password" value="<?php echo esc_attr(get_option('lk_password')); ?>" class="regular-text">
                            <p class="description">Le mot de passe sera masqué pour des raisons de sécurité.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="locky_sender_name">Nom de l'expéditeur SMS</label></th>
                        <td>
                            <input type="text" id="locky_sender_name" name="locky_sender_name" value="<?php echo esc_attr(get_option('locky_sender_name', substr(preg_replace('/[^A-Za-z0-9]/', '', get_bloginfo('name')), 0, 11))); ?>" class="regular-text">
                            <p class="description">Le nom de l'expéditeur qui apparaîtra sur les SMS envoyés via SMSFactor. Maximum 11 caractères alphanumériques.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="lk_smsfactor_token">Token SMSFactor</label></th>
                        <td>
                            <input type="text" id="lk_smsfactor_token" name="lk_smsfactor_token" value="<?php echo esc_attr(get_option('lk_smsfactor_token')); ?>" class="regular-text">
                            <p class="description">Le token SMSFactor est utilisé pour l'envoi des codes par SMS. Assurez-vous de l'avoir configuré correctement.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="locky_door_code">Code de la porte du local</label></th>
                        <td>
                            <input type="text" id="locky_door_code" name="locky_door_code" value="<?php echo esc_attr(get_option('locky_door_code')); ?>" class="regular-text">
                            <p class="description">Ce code sera inclus dans le SMS envoyé au client pour accéder au local.</p>
                        </td>
                    </tr>
                    <!-- AJOUT : Champ pour le SMS Automatique de Fin de Séjour -->
                    <tr>
                        <th scope="row"><label for="locky_sms_checkout_template">SMS de fin d'emprunt</label></th>
                        <td>
                            <?php
                            $default_sms = "Bonjour {client_name}, nous espérons que votre séjour s'est bien passé. Le départ s'effectue avant 11h. Merci !";
                            $sms_value = get_option('locky_sms_checkout_template', $default_sms);
                            ?>
                            <textarea id="locky_sms_checkout_template" name="locky_sms_checkout_template" rows="4" style="width: 100%; max-width: 25em;" class="large-text"><?php echo esc_textarea($sms_value); ?></textarea>
                            <p class="description">Ce message est envoyé automatiquement tous les jours à 10h aux personnes qui ont emprunté un bi la veille.</p>
                        </td>
                    </tr>
                </table>

                <?php submit_button('Sauvegarder'); ?>
            </form>

            <hr>
            <h2>Outils</h2>
            <p class="description">Les noms des cadenas sont mis en cache 1 heure pour limiter les appels à l'API TTLock. Videz le cache si vous venez de renommer un cadenas.</p>
            <a href="<?php echo esc_url($clear_cache_url); ?>" class="button">Vider le cache des noms de cadenas</a>

        </div>
        <?php
    }

    /**
     * Traitement de la suppression d'une réservation (Inchangé)
     */
    public static function handle_delete_reservation() {
        if (!current_user_can('manage_options') || !isset($_GET['action']) || $_GET['action'] !== 'delete') {
            return;
        }

        if (!isset($_GET['_wpnonce']) || !wp_verify_nonce($_GET['_wpnonce'], 'delete_reservation_' . $_GET['id'])) {
            wp_die('Action non autorisée.');
        }

        global $wpdb;
        $table_name = $wpdb->prefix . 'locky_reservations';
        $reservation_id = intval($_GET['id']);

        $reservation = $wpdb->get_row($wpdb->prepare(
            "SELECT generated_code_id, lock_id FROM $table_name WHERE id = %d",
            $reservation_id
        ));

        if ($reservation) {
            Locky_API::lk_revoke_ttlock_code($reservation->lock_id, $reservation->generated_code_id);
        }

        $wpdb->delete($table_name, ['id' => $reservation_id], ['%d']);

        wp_safe_redirect(admin_url('admin.php?page=locky-reservations&deleted=true'));
        exit;
    }

    /**
     * Rendu HTML de la page principale de l'historique (Inchangé)
     */
    public static function render_admin_page() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'locky_reservations';

        if (isset($_GET['deleted']) && $_GET['deleted'] === 'true') {
            echo '<div class="notice notice-success is-dismissible"><p>La réservation a été supprimée avec succès.</p></div>';
        }

        $reservations = $wpdb->get_results("SELECT * FROM $table_name ORDER BY created_at DESC");
        ?>
        <div class="wrap">
            <h1 class="wp-heading-inline">Historique des Réservations Locky</h1>
            <a href="<?php echo admin_url('admin.php?page=locky-settings'); ?>" class="page-title-action">Configurer l'API</a>

            <hr class="wp-header-end">

            <table class="wp-list-table widefat fixed striped table-view-list" style="margin-top: 20px;">
                <thead>
                    <tr>
                        <th scope="col" style="width: 50px; font-weight: bold;">ID</th>
                        <th scope="col" style="font-weight: bold;">Nom / Prénom</th>
                        <th scope="col" style="font-weight: bold;">Téléphone</th>
                        <th scope="col" style="font-weight: bold;">Cadenas (ID)</th>
                        <th scope="col" style="font-weight: bold;">Date début brute</th>
                        <th scope="col" style="font-weight: bold;">Durée</th>
                        <th scope="col" style="font-weight: bold;">Code généré</th>
                        <th scope="col" style="font-weight: bold;">Date de demande</th>
                        <th scope="col" style="width: 100px; font-weight: bold; text-align: center;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($reservations)) : ?>
                        <?php foreach ($reservations as $res) : ?>
                            <?php
                            $delete_url = wp_nonce_url(
                                admin_url('admin.php?page=locky-reservations&action=delete&id=' . $res->id),
                                'delete_reservation_' . $res->id
                            );
                            ?>
                            <tr>
                                <td><code>#<?php echo esc_html($res->id); ?></code></td>
                                <td><strong><?php echo esc_html($res->client_name); ?></strong></td>
                                <td><?php echo esc_html($res->client_phone ? $res->client_phone : '—'); ?></td>
                                <td class="lk-lock-id" data-lock-id="<?php echo esc_attr($res->lock_id); ?>">
                                    <code><?php echo esc_html($res->lock_id); ?></code>
                                </td>
                                <td><code><?php echo esc_html($res->start_date); ?></code></td>
                                <td><?php echo esc_html($res->duration_days); ?> jour<?php echo $res->duration_days > 1 ? 's' : ''; ?></td>
                                <td><span class="notice notice-success" style="padding: 3px 8px; font-weight: bold; font-family: monospace; font-size: 1.1em; display: inline-block; margin: 0;"><?php echo esc_html($res->generated_code); ?></span></td>
                                <td><?php echo esc_html(date_i18n('d/m/Y à H:i', strtotime($res->created_at))); ?></td>
                                <td style="text-align: center; vertical-align: middle;">
                                    <a href="<?php echo esc_url($delete_url); ?>"
                                       class="button button-link-delete"
                                       style="color: #dc2626;"
                                       onclick="return confirm('Êtes-vous sûr de vouloir supprimer cette réservation ?');">
                                        Supprimer
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else : ?>
                        <tr>
                            <td colspan="9" style="text-align: center; padding: 20px; font-style: italic; color: #64748b;">
                                Aucune réservation enregistrée pour le moment.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    /**
     * Gestion de l'export CSV des réservations
     */
    public static function handle_export_csv() {
        if (!isset($_GET['page']) || $_GET['page'] !== 'locky-stats') return;
        if (!isset($_GET['action']) || $_GET['action'] !== 'export_csv') return;
        if (!current_user_can('manage_options')) wp_die('Non autorisé.');
        if (!isset($_GET['_wpnonce']) || !wp_verify_nonce($_GET['_wpnonce'], 'locky_export_csv')) wp_die('Action non autorisée.');

        global $wpdb;
        $table_name = $wpdb->prefix . 'locky_reservations';

        $year = isset($_GET['year']) && is_numeric($_GET['year']) ? intval($_GET['year']) : null;

        if ($year) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM $table_name WHERE YEAR(start_date) = %d ORDER BY start_date ASC",
                $year
            ), ARRAY_A);
            $filename = "reservations-$year.csv";
        } else {
            $rows = $wpdb->get_results("SELECT * FROM $table_name ORDER BY start_date ASC", ARRAY_A);
            $filename = "reservations-toutes.csv";
        }

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $out = fopen('php://output', 'w');
        fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF)); // BOM UTF-8

        fputcsv($out, ['ID', 'Cadenas (ID)', 'Nom client', 'Téléphone', 'Date début', 'Durée (jours)', 'Code généré', 'Date de demande'], ';');

        foreach ($rows as $row) {
            fputcsv($out, [
                $row['id'],
                $row['lock_id'],
                $row['client_name'],
                $row['client_phone'],
                $row['start_date'],
                $row['duration_days'],
                $row['generated_code'],
                $row['created_at'],
            ], ';');
        }

        fclose($out);
        exit;
    }

    /**
     * Rendu HTML de la page statistiques
     */
    public static function render_stats_page() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'locky_reservations';

        // Récupération des années disponibles
        $years = $wpdb->get_col("SELECT DISTINCT YEAR(start_date) FROM $table_name ORDER BY 1 DESC");

        // Année sélectionnée
        $selected_year = isset($_GET['stats_year']) && is_numeric($_GET['stats_year']) ? intval($_GET['stats_year']) : 'all';

        // --- Données : jours par cadenas ---
        if ($selected_year === 'all') {
            $locks_data = $wpdb->get_results(
                "SELECT lock_id, YEAR(start_date) AS year, SUM(duration_days) AS total_days
                 FROM $table_name
                 GROUP BY lock_id, YEAR(start_date)
                 ORDER BY lock_id, year"
            );
        } else {
            $locks_data = $wpdb->get_results($wpdb->prepare(
                "SELECT lock_id, YEAR(start_date) AS year, SUM(duration_days) AS total_days
                 FROM $table_name
                 WHERE YEAR(start_date) = %d
                 GROUP BY lock_id, YEAR(start_date)
                 ORDER BY lock_id",
                $selected_year
            ));
        }

        // --- Données : jours par personne ---
        if ($selected_year === 'all') {
            $persons_data = $wpdb->get_results(
                "SELECT client_name, YEAR(start_date) AS year, SUM(duration_days) AS total_days
                 FROM $table_name
                 GROUP BY client_name, YEAR(start_date)
                 ORDER BY total_days DESC"
            );
        } else {
            $persons_data = $wpdb->get_results($wpdb->prepare(
                "SELECT client_name, YEAR(start_date) AS year, SUM(duration_days) AS total_days
                 FROM $table_name
                 WHERE YEAR(start_date) = %d
                 GROUP BY client_name, YEAR(start_date)
                 ORDER BY total_days DESC",
                $selected_year
            ));
        }

        // Récupération des noms de cadenas depuis l'API (avec cache)
        $lock_names_map = Locky_API::get_lock_names_map();

        // Remplace les lock_id par leur nom dans les données
        foreach ($locks_data as $row) {
            $id = (string)$row->lock_id;
            if (isset($lock_names_map[$id])) {
                $row->lock_id = $lock_names_map[$id];
            }
        }

        // Prépare les structures pour Chart.js
        // Graphique cadenas : labels = noms de cadenas, datasets = années
        $locks_chart   = self::build_chart_data($locks_data,   'lock_id',      $years, $selected_year);
        $persons_chart = self::build_chart_data($persons_data, 'client_name',  $years, $selected_year);

        $export_base = wp_nonce_url(admin_url('admin.php?page=locky-stats&action=export_csv'), 'locky_export_csv');
        $export_all  = $export_base;
        $export_year = $selected_year !== 'all' ? $export_base . '&year=' . $selected_year : null;

        $page_url = admin_url('admin.php?page=locky-stats');
        ?>
        <div class="wrap">
            <h1 class="wp-heading-inline">Statistiques Locky</h1>
            <hr class="wp-header-end">

            <!-- Filtres -->
            <form method="get" action="<?php echo esc_url($page_url); ?>" style="margin: 20px 0; display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
                <input type="hidden" name="page" value="locky-stats">
                <label for="stats_year" style="font-weight: 600;">Afficher l'année :</label>
                <select name="stats_year" id="stats_year" style="min-width: 130px;">
                    <option value="all" <?php selected($selected_year, 'all'); ?>>Toutes les années</option>
                    <?php foreach ($years as $y) : ?>
                        <option value="<?php echo esc_attr($y); ?>" <?php selected($selected_year, intval($y)); ?>><?php echo esc_html($y); ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="button button-primary">Appliquer</button>
            </form>

            <!-- Export CSV -->
            <div style="margin-bottom: 28px; display: flex; gap: 10px; flex-wrap: wrap; align-items: center;">
                <strong>Export CSV :</strong>
                <a href="<?php echo esc_url($export_all); ?>" class="button">⬇ Toutes les réservations</a>
                <?php if ($export_year) : ?>
                    <a href="<?php echo esc_url($export_year); ?>" class="button button-secondary">⬇ Réservations <?php echo esc_html($selected_year); ?></a>
                <?php endif; ?>
            </div>

            <?php if (empty($years)) : ?>
                <p style="font-style: italic; color: #64748b;">Aucune réservation enregistrée pour le moment.</p>
            <?php else : ?>

            <!-- Graphique 1 : Jours par cadenas -->
            <div style="background:#fff; border:1px solid #ccd0d4; border-radius:4px; padding:24px; margin-bottom:28px; max-width:900px;">
                <h2 style="margin-top:0;">Jours de réservation par cadenas</h2>
                <p class="description" style="margin-bottom:16px;">
                    Nombre de jours cumulés par identifiant de cadenas
                    <?php echo $selected_year === 'all' ? '— toutes années confondues (couleurs par année)' : 'pour ' . esc_html($selected_year); ?>.
                </p>
                <canvas id="chartLocks" height="110"></canvas>
            </div>

            <!-- Graphique 2 : Jours par personne -->
            <div style="background:#fff; border:1px solid #ccd0d4; border-radius:4px; padding:24px; max-width:900px;">
                <h2 style="margin-top:0;">Jours de réservation par personne</h2>
                <p class="description" style="margin-bottom:16px;">
                    Nombre de jours cumulés par personne
                    <?php echo $selected_year === 'all' ? '— toutes années confondues (couleurs par année)' : 'pour ' . esc_html($selected_year); ?>.
                </p>
                <canvas id="chartPersons" height="110"></canvas>
            </div>

            <?php endif; ?>
        </div>

        <?php
        // Passage des données des graphiques au script JS externe
        wp_localize_script('locky-stats-js', 'lockyStatsData', [
            'locks'   => $locks_chart,
            'persons' => $persons_chart,
        ]);
    }

    /**
     * Construit la structure de données pour Chart.js depuis les résultats SQL.
     *
     * @param array  $rows          Résultats de la requête (objets avec lock_id/client_name, year, total_days)
     * @param string $label_field   Champ utilisé comme label (lock_id ou client_name)
     * @param array  $years         Liste de toutes les années disponibles
     * @param mixed  $selected_year Année sélectionnée ou 'all'
     */
    private static function build_chart_data(array $rows, string $label_field, array $years, $selected_year): array {
        if (empty($rows)) {
            return ['labels' => [], 'datasets' => []];
        }

        // Collecte des labels uniques (cadenas ou personnes)
        $labels = [];
        foreach ($rows as $row) {
            $lbl = $row->$label_field;
            if (!in_array($lbl, $labels, true)) {
                $labels[] = $lbl;
            }
        }

        if ($selected_year === 'all') {
            // Un dataset par année
            $datasets = [];
            foreach ($years as $y) {
                $data = [];
                foreach ($labels as $lbl) {
                    $val = 0;
                    foreach ($rows as $row) {
                        if ((string)$row->$label_field === (string)$lbl && (string)$row->year === (string)$y) {
                            $val = (int)$row->total_days;
                            break;
                        }
                    }
                    $data[] = $val;
                }
                $datasets[] = ['label' => (string)$y, 'data' => $data];
            }
        } else {
            // Un seul dataset
            $data = [];
            foreach ($labels as $lbl) {
                $val = 0;
                foreach ($rows as $row) {
                    if ((string)$row->$label_field === (string)$lbl) {
                        $val = (int)$row->total_days;
                        break;
                    }
                }
                $data[] = $val;
            }
            $datasets = [['label' => (string)$selected_year, 'data' => $data]];
        }

        return ['labels' => $labels, 'datasets' => $datasets];
    }


    public static function enqueue_admin_assets($hook) {
        if (strpos($hook, 'locky-reservations') === false
            && strpos($hook, 'locky-settings') === false
            && strpos($hook, 'locky-stats') === false) {
            return;
        }

        wp_register_script('locky-admin-js', LK_PLUGIN_URL . 'assets/js/locky-admin.js', [], '1.0.0', true);

        wp_localize_script('locky-admin-js', 'lockyAdminData', [
            'root_url'  => esc_url_raw(rest_url('locky-widget/v1/')),
            'lockNames' => Locky_API::get_lock_names_map(),
        ]);

        wp_enqueue_script('locky-admin-js');

        // Chart.js + script stats uniquement sur la page statistiques
        if (strpos($hook, 'locky-stats') !== false) {
            wp_enqueue_script('chartjs', 'https://cdn.jsdelivr.net/npm/chart.js@4/dist/chart.umd.min.js', [], '4', true);
            wp_register_script('locky-stats-js', LK_PLUGIN_URL . 'assets/js/locky-stats.js', ['chartjs'], '1.0.0', true);
            wp_enqueue_script('locky-stats-js');
        }
    }
}

<?php
/**
 * Plugin Name: CMS Recovery Check
 * Description: Диагностика восстановленного WordPress: доступность, настройки, контент, медиа и журнал.
 * Version: 1.0.0
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: Student Project
 * License: GPL-2.0-or-later
 */
if (!defined('ABSPATH')) { exit; }

final class CMS_Recovery_Check {
    const SLUG = 'cms-recovery-check';

    public function __construct() {
        add_action('admin_menu', [$this, 'register_menu']);
    }

    public function register_menu() {
        add_menu_page('Проверка CMS', 'Проверка CMS', 'manage_options', self::SLUG, [$this, 'render_page'], 'dashicons-shield-alt', 80);
    }

    private function result($title, $ok, $detail, $warning = false) {
        return [
            'title' => $title,
            'status' => $ok ? ($warning ? 'warning' : 'ok') : 'error',
            'detail' => $detail,
        ];
    }

    private function run_checks() {
        global $wpdb;
        $checks = [];
        $home = home_url('/');
        $response = wp_remote_head($home, ['timeout' => 8, 'redirection' => 3, 'sslverify' => true]);
        $http_code = is_wp_error($response) ? 0 : (int) wp_remote_retrieve_response_code($response);
        $checks[] = $this->result(
            'Публичная главная страница',
            !is_wp_error($response) && $http_code >= 200 && $http_code < 400,
            is_wp_error($response) ? $response->get_error_message() : 'HTTP ' . $http_code
        );

        $db_ok = false;
        if (isset($wpdb) && $wpdb instanceof wpdb) {
            $db_ok = $wpdb->check_connection(false);
        }
        $checks[] = $this->result('Подключение к базе данных', (bool) $db_ok, 'Проверка соединения WordPress с базой данных.');

        $checks[] = $this->result('Версия PHP', version_compare(PHP_VERSION, '7.4', '>='), 'Текущая версия: ' . PHP_VERSION);

        $uploads = wp_upload_dir();
        $uploads_ok = empty($uploads['error']) && is_dir($uploads['basedir']) && wp_is_writable($uploads['basedir']);
        $checks[] = $this->result('Каталог загрузок', $uploads_ok, !empty($uploads['error']) ? $uploads['error'] : 'Путь: ' . $uploads['basedir']);

        $theme = wp_get_theme();
        $checks[] = $this->result('Активная тема', $theme->exists(), 'Тема: ' . $theme->get('Name'));

        $active_plugins = (array) get_option('active_plugins', []);
        $checks[] = $this->result('Активные плагины', true, 'Количество активных плагинов: ' . count($active_plugins), true);

        $permalinks = (string) get_option('permalink_structure');
        $checks[] = $this->result('Постоянные ссылки', $permalinks !== '', $permalinks !== '' ? $permalinks : 'Используется структура ссылок по умолчанию.', $permalinks === '');

        $checks[] = $this->result('REST API', function_exists('get_rest_url') && (bool) get_rest_url(), 'Адрес REST API: ' . get_rest_url());

        $cron_disabled = defined('DISABLE_WP_CRON') && DISABLE_WP_CRON;
        $checks[] = $this->result('WP-Cron', !$cron_disabled, $cron_disabled ? 'WP-Cron отключён; проверьте наличие системного планировщика.' : 'WP-Cron не отключён константой.', $cron_disabled);

        $debug_log = WP_CONTENT_DIR . '/debug.log';
        $log_exists = file_exists($debug_log);
        $log_readable = !$log_exists || is_readable($debug_log);
        $log_size = $log_exists && $log_readable ? filesize($debug_log) : 0;
        $checks[] = $this->result(
            'Журнал WordPress',
            $log_readable && (!$log_exists || $log_size === 0),
            !$log_exists ? 'Файл debug.log не найден; это не доказывает отсутствие ошибок.' : ($log_readable ? 'Файл существует; размер: ' . size_format($log_size) . '. Содержимое необходимо просмотреть.' : 'Файл журнала недоступен для чтения.'),
            $log_exists && $log_size > 0
        );

        $checks[] = $this->result('Права администратора', current_user_can('manage_options'), 'Страница доступна текущему пользователю с административными правами.');

        $posts = wp_count_posts('post');
        $pages = wp_count_posts('page');
        $post_count = $posts ? (int) $posts->publish : 0;
        $page_count = $pages ? (int) $pages->publish : 0;
        $checks[] = $this->result('Записи и страницы', $posts !== false && $pages !== false, 'Опубликованные записи: ' . $post_count . '; страницы: ' . $page_count);

        $checks[] = $this->result('Медиа-библиотека', post_type_exists('attachment'), 'Тип вложений WordPress зарегистрирован.');
        return $checks;
    }

    public function render_page() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Недостаточно прав для просмотра этой страницы.', 'cms-recovery-check'));
        }

        $checks = $this->run_checks();
        $counts = ['ok' => 0, 'warning' => 0, 'error' => 0];
        foreach ($checks as $check) {
            $counts[$check['status']]++;
        }

        echo '<div class="wrap"><h1>Проверка восстановленного CMS-сайта</h1>';
        echo '<p>Автоматические проверки текущей установки WordPress. Внутренние ссылки, формы и журналы веб-сервера необходимо дополнительно проверить вручную.</p>';
        echo '<p><strong>Пройдено:</strong> ' . esc_html($counts['ok']) . ' &nbsp; <strong>Предупреждения:</strong> ' . esc_html($counts['warning']) . ' &nbsp; <strong>Ошибки:</strong> ' . esc_html($counts['error']) . '</p>';
        echo '<table class="widefat striped"><thead><tr><th>Проверка</th><th>Статус</th><th>Фактический результат</th></tr></thead><tbody>';

        foreach ($checks as $check) {
            $labels = ['ok' => 'Пройдено', 'warning' => 'Предупреждение', 'error' => 'Ошибка'];
            echo '<tr><td>' . esc_html($check['title']) . '</td><td><strong>' . esc_html($labels[$check['status']]) . '</strong></td><td>' . esc_html($check['detail']) . '</td></tr>';
        }

        echo '</tbody></table>';
        echo '<p><em>Успешный статус подтверждает только конкретную автоматическую проверку. Визуальное отображение, все внутренние ссылки, формы и серверные журналы требуют отдельного тестирования.</em></p></div>';
    }
}

new CMS_Recovery_Check();

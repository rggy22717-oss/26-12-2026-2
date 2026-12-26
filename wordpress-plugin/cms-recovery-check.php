<?php
/**
 * Plugin Name: CMS Recovery Check
 * Description: Учебная диагностика восстановленного WordPress: доступность, настройки, контент, медиа и журналы.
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
        add_action('admin_menu', [$this, 'menu']);
    }
    public function menu() {
        add_menu_page('Проверка CMS', 'Проверка CMS', 'manage_options', self::SLUG, [$this, 'page'], 'dashicons-shield-alt',  spe);
    }
    private function result($title, $ok, $detail, $warning = false) {
        return ['title' => $title, 'status' => $ok ? ($warning ? 'warning' : 'ok') : 'error', 'detail' => $detail];
    }
    private function run_checks() {
        global $wpdb;
        $checks = [];
        $home = home_url('/');
        $response = wp_remote_head($home, ['timeout' => 8, 'redirection' => 3, 'sslverify' => true]);
        $http_ok = !is_wp_error($response) && (int) wp_remote_retrieve_response_code($response) >= 200 && (int) wp_remote_retrieve_response_code($response) < 400;
        $checks[] = $this->result('Публичная главная страница', $http_ok, is_wp_error($response) ? $response->get_error_message() : 'HTTP ' . wp_remote_retrieve_response_code($response));
        $checks[] = $this->result('Подключение к базе данных', !empty($wpdb->check_connection(false)), 'Проверка соединения WordPress с базой данных.');
        $checks[] = $this->result('Версия PHP', version_compare(PHP_VERSION, '7.4', '>='), 'Текущая версия: ' . PHP_VERSION);
        $checks[] = $this->result('Каталог загрузок', wp_is_writable(wp_upload_dir()['basedir']), 'Путь: ' . wp_upload_dir()['basedir']);
        $checks[] = $this->result('Активная тема', (bool) wp_get_theme()->exists(), 'Тема: ' . wp_get_theme()->get('Name'));
        $checks[] = $this->result('Плагины', true, 'Активных плагинов: ' . count((array) get_option('active_plugins', [])), true);
        $checks[] = $this->result('Постоянные ссылки', (string) get_option('permalink_structure') !== '', get_option('permalink_structure') ?: 'Используется структура ссылок по умолчанию.', get_option('permalink_structure') === '');
        $checks[] = $this->result('REST API', (bool) get_rest_url(), 'Адрес REST API: ' . get_rest_url());
        $checks[] = $this->result('WP-Cron', !defined('DISABLE_WP_CRON') || !DISABLE_WP_CRON, 'Проверьте планировщик задач при отключённом WP-Cron.', defined('DISABLE_WP_CRON') && DISABLE_WP_CRON);
        $debug_log = WP_CONTENT_DIR . '/debug.log';
        $log_exists = file_exists($debug_log);
        $checks[] = $this->result('Журнал WordPress', !$log_exists || (is_readable($debug_log) && filesize($debug_log) === 0), $log_exists ? (is_readable($debug_log) ? 'Файл debug.log существует; размер: ' . size_format(filesize($debug_log)) . '. Просмотрите записи вручную.' : 'Файл журнала недоступен для чтения.') : 'Файл debug.log не найден; это не доказывает отсутствие ошибок.', $log_exists && filesize($debug_log) > 0);
        $checks[] = $this->result('Административная авторизация', current_user_can('manage_options'), 'Проверка выполняется в защищённой панели администратора.');
        $checks[] = $this->result('Записи и страницы', (int) wp_count_posts('post')->publish >= 0 && (int) wp_count_posts('page')->publish >= 0, 'Опубликованные записи: ' . (int) wp_count_posts('post')->publish . '; страницы: ' . (int) wp_count_posts('page')->publish);
        $checks[] = $this->result('Медиа-библиотека', post_type_exists('attachment'), 'Тип вложений WordPress зарегистрирован.');
        return $checks;
    }
    public function page() {
        if (!current_user_can('manage_options')) { wp_die(esc_html__('Недостаточно прав для просмотра этой страницы.', 'cms-recovery-check')); }
        $checks = $this->run_checks();
        $counts = ['ok' => 0, 'warning' => 0, 'error' => 0];
        foreach ($checks as $check) { $counts[$check['status']]++; }
        echo '<div class="wrap"><h1>Проверка восстановленного CMS-сайта</h1>';
        echo '<p>Автоматические проверки текущей установки WordPress. Проверка веб-сервера и всех внутренних ссылок требует отдельного внешнего теста.</p>';
        echo '<p><strong>Пройдено:</strong> ' . esc_html($counts['ok']) . ' &nbsp; <strong>Предупреждения:</strong> ' . esc_html($counts['warning']) . ' &nbsp; <strong>Ошибки:</strong> ' . esc_html($counts['error']) . '</p>';
        echo '<table class="widefat striped"><thead><tr><th>Проверка</th><th>Статус</th><th>Фактический результат</th></tr></thead><tbody>';
        foreach ($checks as $check) {
            $label = ['ok' => 'Пройдено', 'warning' => 'Предупреждение', 'error' => 'Ошибка'][$check['status']];
            echo '<tr><td>' . esc_html($check['title']) . '</td><td><strong>' . esc_html($label) . '</strong></td><td>' . esc_html($check['detail']) . '</td></tr>';
        }
        echo '</tbody></table><p><em>Примечание: успешный статус означает прохождение только указанной автоматической проверки. Веб-серверные журналы, формы, ссылки и визуальное отображение нужно проверить отдельно.</em></p></div>';
    }
}
new CMS_Recovery_Check();
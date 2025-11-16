<?php
/**
 * Plugin Name: Elementor to Telegram
 * Plugin URI: https://github.com/slsrnko/elem2tg
 * Description: Автоматически отправляет данные из форм Elementor в Telegram бот или канал
 * Version: 1.0.0
 * Author: Your Name
 * Author URI: https://github.com/slsrnko
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: elementor-to-telegram
 * Domain Path: /languages
 * Requires at least: 5.0
 * Requires PHP: 7.2
 */

// Запрет прямого доступа к файлу
if (!defined('ABSPATH')) {
    exit;
}

// Определение констант плагина
define('E2T_VERSION', '1.0.0');
define('E2T_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('E2T_PLUGIN_URL', plugin_dir_url(__FILE__));
define('E2T_PLUGIN_BASENAME', plugin_basename(__FILE__));

/**
 * Главный класс плагина Elementor to Telegram
 */
class Elementor_To_Telegram {

    /**
     * Единственный экземпляр класса
     */
    private static $instance = null;

    /**
     * Получить экземпляр класса (Singleton)
     */
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Конструктор
     */
    private function __construct() {
        $this->init();
    }

    /**
     * Инициализация плагина
     */
    private function init() {
        // Подключение файлов
        $this->includes();

        // Регистрация хуков
        add_action('plugins_loaded', array($this, 'load_textdomain'));
        add_action('admin_enqueue_scripts', array($this, 'admin_scripts'));

        // Проверка зависимостей
        add_action('admin_notices', array($this, 'check_dependencies'));

        // Активация/деактивация плагина
        register_activation_hook(__FILE__, array($this, 'activate'));
        register_deactivation_hook(__FILE__, array($this, 'deactivate'));
    }

    /**
     * Подключение необходимых файлов
     */
    private function includes() {
        // Подключаем файл настроек админки
        require_once E2T_PLUGIN_DIR . 'includes/admin-settings.php';

        // Подключаем обработчик форм Elementor
        require_once E2T_PLUGIN_DIR . 'includes/elementor-handler.php';

        // Подключаем отправщик в Telegram
        require_once E2T_PLUGIN_DIR . 'includes/telegram-sender.php';
    }

    /**
     * Загрузка текстового домена для переводов
     */
    public function load_textdomain() {
        load_plugin_textdomain(
            'elementor-to-telegram',
            false,
            dirname(E2T_PLUGIN_BASENAME) . '/languages'
        );
    }

    /**
     * Подключение скриптов и стилей для админки
     */
    public function admin_scripts($hook) {
        // Загружаем только на странице настроек плагина
        if ('settings_page_elementor-to-telegram' !== $hook) {
            return;
        }

        wp_enqueue_style(
            'e2t-admin-style',
            E2T_PLUGIN_URL . 'assets/css/admin-style.css',
            array(),
            E2T_VERSION
        );

        wp_enqueue_script(
            'e2t-admin-script',
            E2T_PLUGIN_URL . 'assets/js/admin-script.js',
            array('jquery'),
            E2T_VERSION,
            true
        );
    }

    /**
     * Проверка зависимостей (Elementor должен быть установлен)
     */
    public function check_dependencies() {
        if (!did_action('elementor/loaded')) {
            $class = 'notice notice-error';
            $message = __('Плагин "Elementor to Telegram" требует установки и активации плагина Elementor.', 'elementor-to-telegram');
            printf('<div class="%1$s"><p>%2$s</p></div>', esc_attr($class), esc_html($message));
        }
    }

    /**
     * Действия при активации плагина
     */
    public function activate() {
        // Создаем опции по умолчанию
        if (!get_option('e2t_settings')) {
            add_option('e2t_settings', array(
                'telegram_bot_token' => '',
                'telegram_chat_id' => '',
                'message_template' => "🔔 Новая заявка\n\n{fields}",
                'enable_logging' => false,
            ));
        }
    }

    /**
     * Действия при деактивации плагина
     */
    public function deactivate() {
        // Можно добавить очистку временных данных
    }
}

/**
 * Запуск плагина
 */
function elementor_to_telegram_init() {
    return Elementor_To_Telegram::get_instance();
}

// Инициализация плагина
elementor_to_telegram_init();

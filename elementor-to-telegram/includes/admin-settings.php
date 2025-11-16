<?php
/**
 * Файл настроек админки
 *
 * @package Elementor_To_Telegram
 */

// Запрет прямого доступа
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Класс настроек админки
 */
class E2T_Admin_Settings {

    /**
     * Единственный экземпляр класса
     */
    private static $instance = null;

    /**
     * Получить экземпляр класса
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
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_init', array($this, 'register_settings'));
        add_action('wp_ajax_e2t_test_telegram', array($this, 'ajax_test_telegram'));
    }

    /**
     * Добавление пункта меню в админку
     */
    public function add_admin_menu() {
        add_options_page(
            __('Elementor to Telegram', 'elementor-to-telegram'),
            __('Elementor to Telegram', 'elementor-to-telegram'),
            'manage_options',
            'elementor-to-telegram',
            array($this, 'render_settings_page')
        );
    }

    /**
     * Регистрация настроек
     */
    public function register_settings() {
        register_setting(
            'e2t_settings_group',
            'e2t_settings',
            array($this, 'sanitize_settings')
        );

        // Секция основных настроек
        add_settings_section(
            'e2t_main_section',
            __('Основные настройки', 'elementor-to-telegram'),
            array($this, 'render_main_section'),
            'elementor-to-telegram'
        );

        // Поле: Telegram Bot Token
        add_settings_field(
            'telegram_bot_token',
            __('Токен Telegram бота', 'elementor-to-telegram'),
            array($this, 'render_bot_token_field'),
            'elementor-to-telegram',
            'e2t_main_section'
        );

        // Поле: Telegram Chat ID
        add_settings_field(
            'telegram_chat_id',
            __('ID чата/канала', 'elementor-to-telegram'),
            array($this, 'render_chat_id_field'),
            'elementor-to-telegram',
            'e2t_main_section'
        );

        // Секция настроек сообщения
        add_settings_section(
            'e2t_message_section',
            __('Настройки сообщения', 'elementor-to-telegram'),
            array($this, 'render_message_section'),
            'elementor-to-telegram'
        );

        // Поле: Шаблон сообщения
        add_settings_field(
            'message_template',
            __('Шаблон сообщения', 'elementor-to-telegram'),
            array($this, 'render_message_template_field'),
            'elementor-to-telegram',
            'e2t_message_section'
        );

        // Секция дополнительных настроек
        add_settings_section(
            'e2t_advanced_section',
            __('Дополнительные настройки', 'elementor-to-telegram'),
            array($this, 'render_advanced_section'),
            'elementor-to-telegram'
        );

        // Поле: Включить логирование
        add_settings_field(
            'enable_logging',
            __('Включить логирование', 'elementor-to-telegram'),
            array($this, 'render_logging_field'),
            'elementor-to-telegram',
            'e2t_advanced_section'
        );
    }

    /**
     * Валидация и санитизация настроек
     */
    public function sanitize_settings($input) {
        $sanitized = array();

        // Санитизация токена бота
        if (isset($input['telegram_bot_token'])) {
            $sanitized['telegram_bot_token'] = sanitize_text_field($input['telegram_bot_token']);
        }

        // Санитизация ID чата
        if (isset($input['telegram_chat_id'])) {
            $sanitized['telegram_chat_id'] = sanitize_text_field($input['telegram_chat_id']);
        }

        // Санитизация шаблона сообщения
        if (isset($input['message_template'])) {
            $sanitized['message_template'] = wp_kses_post($input['message_template']);
        }

        // Логирование
        $sanitized['enable_logging'] = isset($input['enable_logging']) ? 1 : 0;

        return $sanitized;
    }

    /**
     * Рендер страницы настроек
     */
    public function render_settings_page() {
        if (!current_user_can('manage_options')) {
            return;
        }

        // Получение сохраненных настроек
        $settings = get_option('e2t_settings');

        ?>
        <div class="wrap">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>

            <?php settings_errors('e2t_messages'); ?>

            <form action="options.php" method="post">
                <?php
                settings_fields('e2t_settings_group');
                do_settings_sections('elementor-to-telegram');
                submit_button(__('Сохранить настройки', 'elementor-to-telegram'));
                ?>
            </form>

            <hr>

            <h2><?php _e('Тестирование подключения', 'elementor-to-telegram'); ?></h2>
            <p><?php _e('Нажмите кнопку ниже, чтобы отправить тестовое сообщение в Telegram.', 'elementor-to-telegram'); ?></p>
            <button type="button" id="e2t-test-telegram" class="button button-secondary">
                <?php _e('Отправить тестовое сообщение', 'elementor-to-telegram'); ?>
            </button>
            <div id="e2t-test-result" style="margin-top: 15px;"></div>

            <script>
            jQuery(document).ready(function($) {
                $('#e2t-test-telegram').on('click', function() {
                    var button = $(this);
                    var resultDiv = $('#e2t-test-result');

                    button.prop('disabled', true).text('<?php _e('Отправка...', 'elementor-to-telegram'); ?>');
                    resultDiv.html('');

                    $.ajax({
                        url: ajaxurl,
                        type: 'POST',
                        data: {
                            action: 'e2t_test_telegram',
                            nonce: '<?php echo wp_create_nonce('e2t_test_telegram'); ?>'
                        },
                        success: function(response) {
                            if (response.success) {
                                resultDiv.html('<div class="notice notice-success inline"><p>' + response.data.message + '</p></div>');
                            } else {
                                resultDiv.html('<div class="notice notice-error inline"><p>' + response.data.message + '</p></div>');
                            }
                        },
                        error: function() {
                            resultDiv.html('<div class="notice notice-error inline"><p><?php _e('Ошибка при отправке запроса.', 'elementor-to-telegram'); ?></p></div>');
                        },
                        complete: function() {
                            button.prop('disabled', false).text('<?php _e('Отправить тестовое сообщение', 'elementor-to-telegram'); ?>');
                        }
                    });
                });
            });
            </script>
        </div>
        <?php
    }

    /**
     * Рендер секции основных настроек
     */
    public function render_main_section() {
        echo '<p>' . __('Укажите данные вашего Telegram бота и ID чата/канала для отправки сообщений.', 'elementor-to-telegram') . '</p>';
    }

    /**
     * Рендер секции настроек сообщения
     */
    public function render_message_section() {
        echo '<p>' . __('Настройте шаблон сообщения, которое будет отправляться в Telegram. Используйте {fields} для вставки всех полей формы.', 'elementor-to-telegram') . '</p>';
    }

    /**
     * Рендер секции дополнительных настроек
     */
    public function render_advanced_section() {
        echo '<p>' . __('Дополнительные опции для работы плагина.', 'elementor-to-telegram') . '</p>';
    }

    /**
     * Рендер поля токена бота
     */
    public function render_bot_token_field() {
        $settings = get_option('e2t_settings');
        $value = isset($settings['telegram_bot_token']) ? $settings['telegram_bot_token'] : '';
        ?>
        <input type="text"
               name="e2t_settings[telegram_bot_token]"
               value="<?php echo esc_attr($value); ?>"
               class="regular-text"
               placeholder="1234567890:ABCdefGHIjklMNOpqrsTUVwxyz">
        <p class="description">
            <?php _e('Получите токен у @BotFather в Telegram.', 'elementor-to-telegram'); ?>
            <a href="https://core.telegram.org/bots#6-botfather" target="_blank"><?php _e('Как создать бота?', 'elementor-to-telegram'); ?></a>
        </p>
        <?php
    }

    /**
     * Рендер поля ID чата
     */
    public function render_chat_id_field() {
        $settings = get_option('e2t_settings');
        $value = isset($settings['telegram_chat_id']) ? $settings['telegram_chat_id'] : '';
        ?>
        <input type="text"
               name="e2t_settings[telegram_chat_id]"
               value="<?php echo esc_attr($value); ?>"
               class="regular-text"
               placeholder="-1001234567890">
        <p class="description">
            <?php _e('ID чата или канала. Для групп начинается с "-", для каналов с "-100".', 'elementor-to-telegram'); ?>
            <a href="https://t.me/userinfobot" target="_blank"><?php _e('Узнать ID', 'elementor-to-telegram'); ?></a>
        </p>
        <?php
    }

    /**
     * Рендер поля шаблона сообщения
     */
    public function render_message_template_field() {
        $settings = get_option('e2t_settings');
        $value = isset($settings['message_template']) ? $settings['message_template'] : "🔔 Новая заявка\n\n{fields}";
        ?>
        <textarea name="e2t_settings[message_template]"
                  rows="10"
                  class="large-text code"><?php echo esc_textarea($value); ?></textarea>
        <p class="description">
            <?php _e('Шаблон сообщения. Используйте {fields} для вставки всех полей формы.', 'elementor-to-telegram'); ?><br>
            <?php _e('Поддерживаются переменные: {form_name}, {form_id}, {date}, {time}, {site_name}, {site_url}', 'elementor-to-telegram'); ?><br>
            <?php _e('Для конкретных полей используйте: {field:название_поля}', 'elementor-to-telegram'); ?>
        </p>
        <?php
    }

    /**
     * Рендер поля логирования
     */
    public function render_logging_field() {
        $settings = get_option('e2t_settings');
        $checked = isset($settings['enable_logging']) && $settings['enable_logging'] ? 'checked' : '';
        ?>
        <label>
            <input type="checkbox"
                   name="e2t_settings[enable_logging]"
                   value="1"
                   <?php echo $checked; ?>>
            <?php _e('Включить логирование отправленных сообщений', 'elementor-to-telegram'); ?>
        </label>
        <p class="description">
            <?php _e('Сохраняет информацию об отправленных сообщениях в лог-файл для отладки.', 'elementor-to-telegram'); ?>
        </p>
        <?php
    }

    /**
     * AJAX обработчик тестовой отправки
     */
    public function ajax_test_telegram() {
        check_ajax_referer('e2t_test_telegram', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Недостаточно прав.', 'elementor-to-telegram')));
        }

        $settings = get_option('e2t_settings');

        if (empty($settings['telegram_bot_token']) || empty($settings['telegram_chat_id'])) {
            wp_send_json_error(array(
                'message' => __('Пожалуйста, заполните токен бота и ID чата перед тестированием.', 'elementor-to-telegram')
            ));
        }

        // Используем класс отправки в Telegram
        require_once E2T_PLUGIN_DIR . 'includes/telegram-sender.php';
        $sender = E2T_Telegram_Sender::get_instance();

        $test_message = "✅ Тестовое сообщение от плагина Elementor to Telegram\n\n";
        $test_message .= "Время: " . current_time('d.m.Y H:i:s') . "\n";
        $test_message .= "Сайт: " . get_bloginfo('name');

        $result = $sender->send_message($test_message);

        if ($result['success']) {
            wp_send_json_success(array(
                'message' => __('✅ Тестовое сообщение успешно отправлено в Telegram!', 'elementor-to-telegram')
            ));
        } else {
            wp_send_json_error(array(
                'message' => sprintf(
                    __('❌ Ошибка отправки: %s', 'elementor-to-telegram'),
                    $result['message']
                )
            ));
        }
    }
}

// Инициализация
E2T_Admin_Settings::get_instance();

<?php
/**
 * Класс для отправки сообщений в Telegram
 *
 * @package Elementor_To_Telegram
 */

// Запрет прямого доступа
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Класс отправки сообщений в Telegram
 */
class E2T_Telegram_Sender {

    /**
     * Единственный экземпляр класса
     */
    private static $instance = null;

    /**
     * URL API Telegram
     */
    private $api_url = 'https://api.telegram.org/bot';

    /**
     * Настройки плагина
     */
    private $settings;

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
        $this->settings = get_option('e2t_settings');
    }

    /**
     * Отправка сообщения в Telegram
     *
     * @param string $message Текст сообщения
     * @param array $extra_params Дополнительные параметры для API
     * @return array Результат отправки ['success' => bool, 'message' => string, 'response' => array]
     */
    public function send_message($message, $extra_params = array()) {
        // Проверка настроек
        if (empty($this->settings['telegram_bot_token'])) {
            return array(
                'success' => false,
                'message' => __('Не указан токен Telegram бота', 'elementor-to-telegram'),
                'response' => null
            );
        }

        if (empty($this->settings['telegram_chat_id'])) {
            return array(
                'success' => false,
                'message' => __('Не указан ID чата', 'elementor-to-telegram'),
                'response' => null
            );
        }

        // Формирование URL API
        $url = $this->api_url . $this->settings['telegram_bot_token'] . '/sendMessage';

        // Параметры запроса
        $params = array_merge(array(
            'chat_id' => $this->settings['telegram_chat_id'],
            'text' => $message,
            'parse_mode' => 'HTML',
            'disable_web_page_preview' => true
        ), $extra_params);

        // Отправка запроса
        $response = wp_remote_post($url, array(
            'timeout' => 30,
            'body' => $params,
            'sslverify' => true
        ));

        // Обработка ошибок
        if (is_wp_error($response)) {
            $error_message = $response->get_error_message();
            $this->log_error('WP Error: ' . $error_message);

            return array(
                'success' => false,
                'message' => $error_message,
                'response' => null
            );
        }

        // Получение тела ответа
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        // Проверка успешности отправки
        if (isset($data['ok']) && $data['ok'] === true) {
            $this->log_success($message, $data);

            return array(
                'success' => true,
                'message' => __('Сообщение успешно отправлено', 'elementor-to-telegram'),
                'response' => $data
            );
        } else {
            $error_message = isset($data['description']) ? $data['description'] : __('Неизвестная ошибка', 'elementor-to-telegram');
            $this->log_error('Telegram API Error: ' . $error_message, $data);

            return array(
                'success' => false,
                'message' => $error_message,
                'response' => $data
            );
        }
    }

    /**
     * Форматирование сообщения по шаблону
     *
     * @param array $form_data Данные формы
     * @param array $metadata Метаданные (название формы, ID и т.д.)
     * @return string Отформатированное сообщение
     */
    public function format_message($form_data, $metadata = array()) {
        $template = isset($this->settings['message_template'])
            ? $this->settings['message_template']
            : "🔔 Новая заявка\n\n{fields}";

        // Формирование строки с полями
        $fields_text = $this->format_fields($form_data);

        // Замена основной переменной {fields}
        $message = str_replace('{fields}', $fields_text, $template);

        // Замена метаданных
        $replacements = array(
            '{form_name}' => isset($metadata['form_name']) ? $metadata['form_name'] : '',
            '{form_id}' => isset($metadata['form_id']) ? $metadata['form_id'] : '',
            '{date}' => current_time('d.m.Y'),
            '{time}' => current_time('H:i:s'),
            '{site_name}' => get_bloginfo('name'),
            '{site_url}' => get_bloginfo('url'),
        );

        $message = str_replace(array_keys($replacements), array_values($replacements), $message);

        // Замена конкретных полей {field:название}
        foreach ($form_data as $field_name => $field_value) {
            $placeholder = '{field:' . $field_name . '}';
            $message = str_replace($placeholder, $this->sanitize_field_value($field_value), $message);
        }

        // Экранирование HTML для Telegram
        $message = $this->escape_html($message);

        return $message;
    }

    /**
     * Форматирование полей формы
     *
     * @param array $form_data Данные формы
     * @return string Отформатированные поля
     */
    private function format_fields($form_data) {
        $fields = array();

        foreach ($form_data as $field_name => $field_value) {
            // Пропускаем служебные поля
            if (in_array($field_name, array('_wpcf7', '_wpcf7_version', '_wpcf7_locale', '_wpcf7_unit_tag',
                                            '_wpcf7_container_post', '_wpcf7_posted_data_hash'))) {
                continue;
            }

            // Форматируем название поля (убираем подчеркивания, делаем первую букву заглавной)
            $label = ucfirst(str_replace(array('_', '-'), ' ', $field_name));

            // Форматируем значение
            $value = $this->sanitize_field_value($field_value);

            if (!empty($value)) {
                $fields[] = "<b>" . $label . ":</b> " . $value;
            }
        }

        return implode("\n", $fields);
    }

    /**
     * Санитизация значения поля
     *
     * @param mixed $value Значение поля
     * @return string Санитизированное значение
     */
    private function sanitize_field_value($value) {
        if (is_array($value)) {
            return implode(', ', array_map(array($this, 'sanitize_field_value'), $value));
        }

        return trim(strip_tags($value));
    }

    /**
     * Экранирование HTML для Telegram
     *
     * @param string $text Текст
     * @return string Экранированный текст
     */
    private function escape_html($text) {
        // Сохраняем разрешенные теги
        $allowed_tags = array('<b>', '</b>', '<i>', '</i>', '<code>', '</code>',
                              '<pre>', '</pre>', '<a>', '</a>', '<strong>', '</strong>',
                              '<em>', '</em>');

        // Временно заменяем разрешенные теги
        $placeholders = array();
        foreach ($allowed_tags as $i => $tag) {
            $placeholder = '___TAG_' . $i . '___';
            $placeholders[$placeholder] = $tag;
            $text = str_replace($tag, $placeholder, $text);
        }

        // Экранируем специальные символы
        $text = htmlspecialchars($text, ENT_NOQUOTES, 'UTF-8');

        // Возвращаем разрешенные теги
        $text = str_replace(array_keys($placeholders), array_values($placeholders), $text);

        return $text;
    }

    /**
     * Логирование успешной отправки
     *
     * @param string $message Отправленное сообщение
     * @param array $response Ответ API
     */
    private function log_success($message, $response) {
        if (!isset($this->settings['enable_logging']) || !$this->settings['enable_logging']) {
            return;
        }

        $log_entry = array(
            'timestamp' => current_time('mysql'),
            'status' => 'success',
            'message' => $message,
            'response' => $response
        );

        $this->write_log($log_entry);
    }

    /**
     * Логирование ошибки
     *
     * @param string $error_message Сообщение об ошибке
     * @param mixed $data Дополнительные данные
     */
    private function log_error($error_message, $data = null) {
        if (!isset($this->settings['enable_logging']) || !$this->settings['enable_logging']) {
            return;
        }

        $log_entry = array(
            'timestamp' => current_time('mysql'),
            'status' => 'error',
            'message' => $error_message,
            'data' => $data
        );

        $this->write_log($log_entry);
    }

    /**
     * Запись в лог-файл
     *
     * @param array $entry Запись лога
     */
    private function write_log($entry) {
        $upload_dir = wp_upload_dir();
        $log_dir = $upload_dir['basedir'] . '/elementor-to-telegram-logs';

        // Создаем директорию для логов если не существует
        if (!file_exists($log_dir)) {
            wp_mkdir_p($log_dir);

            // Создаем .htaccess для защиты логов
            file_put_contents(
                $log_dir . '/.htaccess',
                "deny from all\n"
            );
        }

        $log_file = $log_dir . '/log-' . date('Y-m-d') . '.json';

        // Читаем существующий лог
        $logs = array();
        if (file_exists($log_file)) {
            $content = file_get_contents($log_file);
            $logs = json_decode($content, true);
            if (!is_array($logs)) {
                $logs = array();
            }
        }

        // Добавляем новую запись
        $logs[] = $entry;

        // Ограничиваем размер лога (максимум 1000 записей)
        if (count($logs) > 1000) {
            $logs = array_slice($logs, -1000);
        }

        // Сохраняем лог
        file_put_contents($log_file, json_encode($logs, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }
}

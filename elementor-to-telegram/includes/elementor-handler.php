<?php
/**
 * Обработчик форм Elementor
 *
 * @package Elementor_To_Telegram
 */

// Запрет прямого доступа
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Класс обработки форм Elementor
 */
class E2T_Elementor_Handler {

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
        // Хук для перехвата отправки форм Elementor Pro
        add_action('elementor_pro/forms/new_record', array($this, 'handle_form_submission'), 10, 2);

        // Альтернативный хук для более старых версий Elementor Pro
        add_action('elementor_pro/forms/mail_sent', array($this, 'handle_form_submission_legacy'), 10, 2);
    }

    /**
     * Обработка отправки формы (новый метод для Elementor Pro)
     *
     * @param \ElementorPro\Modules\Forms\Classes\Form_Record $record Объект записи формы
     * @param \ElementorPro\Modules\Forms\Classes\Ajax_Handler $ajax_handler Обработчик AJAX
     */
    public function handle_form_submission($record, $ajax_handler) {
        // Проверяем, что Elementor Pro загружен
        if (!class_exists('\ElementorPro\Modules\Forms\Classes\Form_Record')) {
            return;
        }

        // Получаем сырые данные формы
        $raw_fields = $record->get('fields');

        // Получаем метаданные формы
        $form_name = $record->get_form_settings('form_name');
        $form_id = $record->get_form_settings('id');

        // Форматируем данные полей
        $form_data = array();
        foreach ($raw_fields as $field_id => $field) {
            $field_name = !empty($field['title']) ? $field['title'] : $field_id;
            $form_data[$field_name] = $field['value'];
        }

        // Метаданные
        $metadata = array(
            'form_name' => $form_name,
            'form_id' => $form_id,
            'submission_time' => current_time('mysql'),
        );

        // Отправляем в Telegram
        $this->send_to_telegram($form_data, $metadata);
    }

    /**
     * Обработка отправки формы (устаревший метод для совместимости)
     *
     * @param array $record Массив с данными формы
     * @param \ElementorPro\Modules\Forms\Classes\Ajax_Handler $ajax_handler Обработчик AJAX
     */
    public function handle_form_submission_legacy($record, $ajax_handler) {
        // Проверяем наличие данных
        if (empty($record) || !is_array($record)) {
            return;
        }

        // Получаем данные формы
        $form_data = isset($record['fields']) ? $record['fields'] : array();
        $form_name = isset($record['form_name']) ? $record['form_name'] : '';
        $form_id = isset($record['id']) ? $record['id'] : '';

        // Форматируем данные
        $formatted_data = array();
        foreach ($form_data as $field_id => $field) {
            $field_name = isset($field['title']) ? $field['title'] : $field_id;
            $field_value = isset($field['value']) ? $field['value'] : '';
            $formatted_data[$field_name] = $field_value;
        }

        // Метаданные
        $metadata = array(
            'form_name' => $form_name,
            'form_id' => $form_id,
            'submission_time' => current_time('mysql'),
        );

        // Отправляем в Telegram
        $this->send_to_telegram($formatted_data, $metadata);
    }

    /**
     * Отправка данных в Telegram
     *
     * @param array $form_data Данные формы
     * @param array $metadata Метаданные
     */
    private function send_to_telegram($form_data, $metadata) {
        // Проверяем, что есть данные для отправки
        if (empty($form_data)) {
            return;
        }

        // Получаем экземпляр класса отправки
        $sender = E2T_Telegram_Sender::get_instance();

        // Форматируем сообщение
        $message = $sender->format_message($form_data, $metadata);

        // Отправляем сообщение
        $result = $sender->send_message($message);

        // Логируем результат (опционально)
        if (!$result['success']) {
            // Можно добавить дополнительное логирование или уведомления
            error_log('Elementor to Telegram: ' . $result['message']);
        }

        /**
         * Хук после попытки отправки в Telegram
         *
         * @param array $result Результат отправки
         * @param array $form_data Данные формы
         * @param array $metadata Метаданные
         */
        do_action('e2t_after_send', $result, $form_data, $metadata);
    }

    /**
     * Добавление пользовательского действия после отправки формы
     * (для будущих расширений)
     */
    public function add_form_action() {
        // Резерв для добавления кастомного действия в Elementor Forms Actions
        // Может быть использован для более гибкой настройки
    }
}

// Инициализация только если Elementor активен
add_action('elementor/loaded', function() {
    E2T_Elementor_Handler::get_instance();
});

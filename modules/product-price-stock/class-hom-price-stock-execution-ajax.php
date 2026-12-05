<?php

defined('ABSPATH') || exit;

final class HOM_Price_Stock_Execution_Ajax {

    public static function handle(): void {

        if (
            !current_user_can(HOM_Capabilities::CAP_ACCESS_PANEL)
            || !current_user_can(HOM_Capabilities::CAP_MANAGE_PRODUCT_PRICES)
        ) {
            wp_send_json_error([
                'message' => 'دسترسی غیرمجاز.',
            ], 403);
        }

        if (!check_ajax_referer(
            'hom_execute_prices',
            'nonce',
            false
        )) {
            wp_send_json_error([
                'message' => 'اعتبار درخواست منقضی شده است.',
            ], 403);
        }

        $uuid = isset($_POST['job_uuid'])
            && is_string($_POST['job_uuid'])
            ? wp_unslash($_POST['job_uuid'])
            : '';

        $step = isset($_POST['step'])
            && is_string($_POST['step'])
            ? wp_unslash($_POST['step'])
            : '';

        if (
            $step !== 'discover'
            && !wp_is_uuid($uuid, 4)
        ) {
            wp_send_json_error([
                'message' => 'شناسه عملیات نامعتبر است.',
            ], 400);
        }

        try {

            switch ($step) {

                case 'discover':

                    $result =
                        HOM_Price_Stock_Jobs::discover_active_execution();

                    break;


                case 'start':

                    $confirmation_version =
                        isset($_POST['confirmation_version'])
                        && is_string($_POST['confirmation_version'])
                        ? wp_unslash($_POST['confirmation_version'])
                        : '';

                    $result = HOM_Price_Stock_Jobs::start_execution(
                        $uuid,
                        $confirmation_version
                    );

                    break;

                case 'batch':
                    $result = HOM_Price_Stock_Jobs::process_batch($uuid);
                    break;

                case 'progress':
                    $result = HOM_Price_Stock_Jobs::get_progress($uuid);
                    break;

                case 'recover':
                    $result = HOM_Price_Stock_Jobs::recover_execution($uuid);
                    break;

                case 'finalize':
                    $result = HOM_Price_Stock_Jobs::finalize_execution($uuid);

                    if (in_array(
                        $result['status'],
                        ['completed', 'partial', 'failed'],
                        true
                    )) {
                        $result = HOM_Price_Stock_Jobs::get_execution_results($uuid);
                    }

                    break;

                case 'results':
                    $result = HOM_Price_Stock_Jobs::get_execution_results($uuid);
                    break;

                default:
                    throw new InvalidArgumentException(
                        'مرحله عملیات معتبر نیست.'
                    );
            }

            wp_send_json_success($result);

        } catch (InvalidArgumentException $e) {

            wp_send_json_error([
                'message' => $e->getMessage(),
            ], 400);

        } catch (RuntimeException $e) {

            wp_send_json_error([
                'message' => $e->getMessage(),
            ], 409);

        } catch (Throwable $e) {

            error_log(
                'HOM price execution: ' . $e->getMessage()
            );

            wp_send_json_error([
                'message' => 'خطای غیرمنتظره در پردازش عملیات.',
            ], 500);
        }
    }
}

add_action(
    'wp_ajax_hom_execute_prices',
    [HOM_Price_Stock_Execution_Ajax::class, 'handle']
);

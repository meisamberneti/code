<?php
/*
Plugin Name: WP Exam Pro (Single File)
Description: افزونه آزمون آنلاین تک‌فایلی: مدیریت بانک سوال، سوالات، آزمون‌ها، نتایج، شورتکدها + ویرایش کامل سوال/آزمون.
Version: 2.1.0
Author: GPT-5
*/

if (!defined('ABSPATH')) exit;

/* =========================================================
 * Constants
 * =======================================================*/
define('WEP_SF_VER', '2.1.0');
define('WEP_SF_TABLE', $GLOBALS['wpdb']->prefix . 'wep_results');

/* =========================================================
 * Activation: Create Results Table
 * =======================================================*/
register_activation_hook(__FILE__, function () {
    global $wpdb;
    $table = WEP_SF_TABLE;
    $charset = $wpdb->get_charset_collate();
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    $sql = "CREATE TABLE {$table} (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        exam_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
        user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
        user_name VARCHAR(191) NOT NULL DEFAULT '',
        phone VARCHAR(50) NOT NULL DEFAULT '',
        total_questions INT NOT NULL DEFAULT 0,
        correct_answers INT NOT NULL DEFAULT 0,
        percentage DECIMAL(6,2) NOT NULL DEFAULT 0.00,
        rank_no INT NOT NULL DEFAULT 0,
        status VARCHAR(20) NOT NULL DEFAULT '',
        paid TINYINT(1) NOT NULL DEFAULT 1,
        payment_mode VARCHAR(20) NOT NULL DEFAULT 'before',
        started_at DATETIME NULL,
        finished_at DATETIME NULL,
        answers LONGTEXT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY exam_idx (exam_id),
        KEY user_idx (user_id),
        KEY rank_idx (rank_no),
        KEY created_idx (created_at)
    ) {$charset};";
    dbDelta($sql);
});

/* =========================================================
 * Register CPT/Taxonomy
 * =======================================================*/
add_action('init', function () {
    register_post_type('wep_question', [
        'label' => 'سوالات',
        'public' => false,
        'show_ui' => false,
        'supports' => ['title'],
    ]);

    register_post_type('wep_exam', [
        'label' => 'آزمون‌ها',
        'public' => false,
        'show_ui' => false,
        'supports' => ['title'],
    ]);

    register_taxonomy('wep_question_bank', ['wep_question'], [
        'labels' => [
            'name' => 'بانک‌های سوال',
            'singular_name' => 'بانک سوال'
        ],
        'public' => false,
        'show_ui' => false,
        'hierarchical' => false,
    ]);
});

/* =========================================================
 * Helpers
 * =======================================================*/
function wep_sf_get_q_meta($qid) {
    return [
        'q_text_image' => (int)get_post_meta($qid, '_wep_q_text_image', true),
        'q_main_image' => (int)get_post_meta($qid, '_wep_q_main_image', true),
        'opt1' => (string)get_post_meta($qid, '_wep_opt_1', true),
        'opt2' => (string)get_post_meta($qid, '_wep_opt_2', true),
        'opt3' => (string)get_post_meta($qid, '_wep_opt_3', true),
        'opt4' => (string)get_post_meta($qid, '_wep_opt_4', true),
        'correct' => (int)get_post_meta($qid, '_wep_correct', true),
        'explain_text' => (string)get_post_meta($qid, '_wep_explain_text', true),
        'explain_image' => (int)get_post_meta($qid, '_wep_explain_image', true),
        'difficulty' => (int)get_post_meta($qid, '_wep_difficulty', true),
    ];
}
function wep_sf_get_exam_meta($eid) {
    return [
        'bank' => (int)get_post_meta($eid, '_wep_bank', true),
        'image' => (int)get_post_meta($eid, '_wep_image', true),
        'count' => (int)get_post_meta($eid, '_wep_count', true),
        'time' => (int)get_post_meta($eid, '_wep_time', true),
        'price' => (float)get_post_meta($eid, '_wep_price', true),
        'pay_mode' => (string)(get_post_meta($eid, '_wep_pay_mode', true) ?: 'before'),
        'show_key' => (int)get_post_meta($eid, '_wep_show_key', true),
        'show_result' => (int)get_post_meta($eid, '_wep_show_result', true),
        'pick_mode' => (string)(get_post_meta($eid, '_wep_pick_mode', true) ?: 'shuffle'),
        'manual_questions' => (array)(get_post_meta($eid, '_wep_manual_questions', true) ?: []),
    ];
}
function wep_sf_bank_dropdown($name='bank', $selected=0, $id='') {
    $terms = get_terms(['taxonomy'=>'wep_question_bank','hide_empty'=>false]);
    $id_attr = $id ? ' id="'.esc_attr($id).'"' : '';
    echo '<select class="wep-input" name="'.esc_attr($name).'"'.$id_attr.'>';
    echo '<option value="0">— انتخاب بانک —</option>';
    if (!is_wp_error($terms) && $terms) {
        foreach ($terms as $t) {
            echo '<option value="'.(int)$t->term_id.'" '.selected((int)$selected, (int)$t->term_id, false).'>'.esc_html($t->name).'</option>';
        }
    }
    echo '</select>';
}
function wep_sf_admin_header($title, $subtitle = '') {
    echo '<div class="wep-head">';
    echo '<div><h1>'.esc_html($title).'</h1>';
    if ($subtitle) echo '<p class="wep-muted">'.esc_html($subtitle).'</p>';
    echo '</div></div>';
}

/* =========================================================
 * Admin Menu
 * =======================================================*/
add_action('admin_menu', function () {
    add_menu_page('WP Exam Pro', 'WP Exam Pro', 'manage_options', 'wep-dashboard', 'wep_sf_page_dashboard', 'dashicons-welcome-learn-more', 26);

    add_submenu_page('wep-dashboard', 'بانک‌ها', 'بانک‌ها', 'manage_options', 'wep-banks', 'wep_sf_page_banks');
    add_submenu_page('wep-dashboard', 'افزودن سوال', 'افزودن سوال', 'manage_options', 'wep-add-question', 'wep_sf_page_add_question');
    add_submenu_page('wep-dashboard', 'لیست سوالات', 'لیست سوالات', 'manage_options', 'wep-questions', 'wep_sf_page_questions_list');
    add_submenu_page('wep-dashboard', 'افزودن آزمون', 'افزودن آزمون', 'manage_options', 'wep-add-exam', 'wep_sf_page_add_exam');
    add_submenu_page('wep-dashboard', 'لیست آزمون‌ها', 'لیست آزمون‌ها', 'manage_options', 'wep-exams', 'wep_sf_page_exams_list');
    add_submenu_page('wep-dashboard', 'نتایج', 'نتایج', 'manage_options', 'wep-results', 'wep_sf_page_results');
    add_submenu_page('wep-dashboard', 'تنظیمات', 'تنظیمات', 'manage_options', 'wep-settings', 'wep_sf_page_settings');
});

/* =========================================================
 * Admin Assets (Modern UI)
 * =======================================================*/
add_action('admin_enqueue_scripts', function ($hook) {
    if (strpos($hook, 'wep-') === false) return;

    wp_enqueue_media();

    wp_register_style('wep-sf-admin', false);
    wp_enqueue_style('wep-sf-admin');
    wp_add_inline_style('wep-sf-admin', "
        :root{
            --wep-bg:#f6f8fc;
            --wep-surface:#ffffff;
            --wep-text:#0f172a;
            --wep-muted:#64748b;
            --wep-border:#e2e8f0;
            --wep-primary:#2563eb;
            --wep-primary-2:#1d4ed8;
            --wep-success:#16a34a;
            --wep-danger:#dc2626;
            --wep-shadow:0 10px 30px rgba(2,6,23,.06);
            --wep-radius:14px;
        }

        .toplevel_page_wep-dashboard, .wp-admin[class*='wep-'] { background:var(--wep-bg); }
        .wep-wrap{max-width:1240px;margin-top:16px}
        .wep-head{display:flex;justify-content:space-between;align-items:center;margin:8px 0 16px}
        .wep-head h1{margin:0;font-size:24px;line-height:1.2;color:var(--wep-text);font-weight:800}
        .wep-muted{color:var(--wep-muted);font-size:13px}

        .wep-card{
            background:var(--wep-surface);
            border:1px solid var(--wep-border);
            border-radius:var(--wep-radius);
            padding:16px;
            margin:14px 0;
            box-shadow:var(--wep-shadow)
        }

        .wep-stats{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}
        .wep-stat{padding:16px;border:1px solid var(--wep-border);border-radius:12px;background:#fff}
        .wep-stat .num{font-size:24px;font-weight:800;color:var(--wep-text)}
        .wep-stat .lbl{font-size:12px;color:var(--wep-muted);margin-top:4px}

        .wep-grid{display:grid;grid-template-columns:repeat(12,minmax(0,1fr));gap:12px}
        .wep-col-6{grid-column:span 6}.wep-col-4{grid-column:span 4}.wep-col-3{grid-column:span 3}.wep-col-12{grid-column:span 12}

        .wep-inline{display:flex;gap:8px;align-items:center;flex-wrap:wrap}
        .wep-mt{margin-top:12px}

        .wep-wrap label{display:block;font-size:12px;color:var(--wep-muted);margin-bottom:6px;font-weight:600}
        .wep-input, .wep-wrap input[type=text], .wep-wrap input[type=number], .wep-wrap textarea, .wep-wrap select{
            width:100%;
            min-height:38px;
            border:1px solid var(--wep-border);
            border-radius:10px;
            background:#fff;
            padding:8px 10px;
            color:var(--wep-text);
            box-shadow:none;
            outline:none
        }
        .wep-wrap textarea{min-height:110px;resize:vertical}
        .wep-input:focus, .wep-wrap input[type=text]:focus, .wep-wrap input[type=number]:focus, .wep-wrap textarea:focus, .wep-wrap select:focus{
            border-color:#93c5fd;
            box-shadow:0 0 0 3px rgba(37,99,235,.12)
        }

        .wep-wrap .button{
            border-radius:10px !important;
            border:1px solid var(--wep-border);
            min-height:36px;
            padding:0 12px;
            display:inline-flex;align-items:center;justify-content:center;
            transition:all .2s ease;
        }
        .wep-wrap .button:hover{transform:translateY(-1px)}
        .wep-wrap .button-primary{
            background:linear-gradient(135deg,var(--wep-primary),var(--wep-primary-2)) !important;
            border:none !important;
            color:#fff !important;
            box-shadow:0 8px 18px rgba(37,99,235,.25)
        }

        .wep-pill{
            display:inline-flex;align-items:center;gap:6px;
            background:#eff6ff;border:1px solid #dbeafe;color:#1e40af;
            border-radius:999px;padding:6px 10px;margin:3px;font-size:12px;font-weight:600
        }
        .wep-pill button{border:none;background:none;color:var(--wep-danger);cursor:pointer;font-size:14px;line-height:1}

        .wep-table-wrap{overflow:auto;border:1px solid var(--wep-border);border-radius:12px}
        .wep-table{width:100%;border-collapse:separate;border-spacing:0;background:#fff;min-width:860px}
        .wep-table th,.wep-table td{padding:10px 12px;text-align:center;border-bottom:1px solid #eef2f7;vertical-align:middle}
        .wep-table thead th{
            position:sticky;top:0;background:#f8fafc;color:#0f172a;
            font-weight:700;border-bottom:1px solid var(--wep-border)
        }
        .wep-table tbody tr:hover{background:#f8fbff}
        .wep-actions .button{margin:2px}

        .wep-search-box{position:relative}
        .wep-search-results{
            position:absolute;z-index:999;background:#fff;border:1px solid var(--wep-border);
            border-radius:10px;max-height:240px;overflow:auto;width:100%;box-shadow:var(--wep-shadow);margin-top:6px
        }
        .wep-search-item{padding:10px;cursor:pointer;border-bottom:1px solid #f1f5f9}
        .wep-search-item:last-child{border-bottom:none}
        .wep-search-item:hover{background:#eff6ff}

        #wep-q-msg, #wep-e-msg{font-weight:700;color:var(--wep-success)}
        code{background:#f1f5f9;padding:2px 6px;border-radius:6px}

        @media (max-width: 1024px){
            .wep-stats{grid-template-columns:1fr}
            .wep-col-6,.wep-col-4,.wep-col-3,.wep-col-12{grid-column:span 12}
        }
    ");

    wp_register_script('wep-sf-admin', false, ['jquery'], WEP_SF_VER, true);
    wp_enqueue_script('wep-sf-admin');
    wp_localize_script('wep-sf-admin', 'wepSF', [
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('wep_sf_admin_nonce'),
    ]);

    wp_add_inline_script('wep-sf-admin', "
        jQuery(function($){
            function pickImage(btn){
                const target = btn.data('target');
                const frame = wp.media({title:'انتخاب تصویر', multiple:false});
                frame.on('select', function(){
                    const a = frame.state().get('selection').first().toJSON();
                    $('#'+target).val(a.id).trigger('change');
                    $('#'+target+'-preview').html('<img src=\"'+a.url+'\" style=\"max-width:120px;border-radius:10px;border:1px solid #e2e8f0\">');
                });
                frame.open();
            }
            $(document).on('click','.wep-pick-image',function(e){e.preventDefault(); pickImage($(this));});

            function payloadQuestion(){
                return {
                    title: $('#wep-q-title').val(),
                    bank: $('#wep-q-bank').val(),
                    q_text_image: $('#wep-q-text-image').val(),
                    q_main_image: $('#wep-q-main-image').val(),
                    opt1: $('#wep-opt1').val(),
                    opt2: $('#wep-opt2').val(),
                    opt3: $('#wep-opt3').val(),
                    opt4: $('#wep-opt4').val(),
                    correct: $('#wep-correct').val(),
                    explain_text: $('#wep-explain-text').val(),
                    explain_image: $('#wep-explain-image').val(),
                    difficulty: $('#wep-difficulty').val()
                };
            }
            function payloadExam(){
                const manual = [];
                $('.wep-manual-item').each(function(){ manual.push($(this).data('id')); });
                return {
                    name: $('#wep-e-name').val(),
                    bank: $('#wep-e-bank').val(),
                    image: $('#wep-e-image').val(),
                    count: $('#wep-e-count').val(),
                    time: $('#wep-e-time').val(),
                    price: $('#wep-e-price').val(),
                    pay_mode: $('#wep-e-pay-mode').val(),
                    show_key: $('#wep-e-show-key').is(':checked') ? 1 : 0,
                    show_result: $('#wep-e-show-result').is(':checked') ? 1 : 0,
                    pick_mode: $('input[name=wep_pick_mode]:checked').val() || 'shuffle',
                    manual_questions: manual
                };
            }

            $(document).on('click','#wep-save-question', function(e){
                e.preventDefault();
                const isEdit = $(this).data('edit') == 1;
                const action = isEdit ? 'wep_sf_update_question' : 'wep_sf_save_question';
                const data = payloadQuestion();
                if(isEdit) data.question_id = $('#wep-question-id').val();

                $.post(wepSF.ajaxUrl, Object.assign({action:action, nonce:wepSF.nonce}, data), function(res){
                    if(!res.success){ $('#wep-q-msg').text(res.data || 'خطا'); return; }
                    $('#wep-q-msg').text('ذخیره شد ✅');
                    if(!isEdit){
                        $('#wep-q-shortcode').val('[wep_question id=\"'+res.data.id+'\"]');
                        $('#wep-q-title,#wep-opt1,#wep-opt2,#wep-opt3,#wep-opt4,#wep-explain-text').val('');
                    }
                });
            });

            $(document).on('click','#wep-save-exam', function(e){
                e.preventDefault();
                const isEdit = $(this).data('edit') == 1;
                const action = isEdit ? 'wep_sf_update_exam' : 'wep_sf_save_exam';
                const data = payloadExam();
                if(isEdit) data.exam_id = $('#wep-exam-id').val();

                $.post(wepSF.ajaxUrl, Object.assign({action:action, nonce:wepSF.nonce}, data), function(res){
                    if(!res.success){ $('#wep-e-msg').text(res.data || 'خطا'); return; }
                    $('#wep-e-msg').text('ذخیره شد ✅');
                    $('#wep-e-shortcode').val(res.data.shortcode);
                });
            });

            $(document).on('keyup','#wep-search-q', function(){
                const q = $(this).val();
                const bank = $('#wep-e-bank').val() || 0;
                if(q.length < 2){ $('#wep-search-results').empty(); return; }
                $.post(wepSF.ajaxUrl, {action:'wep_sf_search_questions', nonce:wepSF.nonce, q:q, bank:bank}, function(res){
                    if(!res.success) return;
                    const box = $('#wep-search-results').empty();
                    res.data.forEach(function(item){
                        box.append('<div class=\"wep-search-item\" data-id=\"'+item.id+'\">#'+item.id+' - '+item.title+'</div>');
                    });
                });
            });

            $(document).on('click','.wep-search-item', function(){
                const id = parseInt($(this).data('id'),10);
                const title = $(this).text();
                if($('.wep-manual-item[data-id='+id+']').length) return;
                $('#wep-manual-list').append(
                    '<span class=\"wep-pill wep-manual-item\" data-id=\"'+id+'\">'+title+' <button type=\"button\" class=\"wep-remove-manual\">×</button></span>'
                );
            });
            $(document).on('click','.wep-remove-manual', function(){ $(this).closest('.wep-manual-item').remove(); });

            function toggleManual(){ $('.wep-manual-wrap').toggle($('input[name=wep_pick_mode]:checked').val()==='manual'); }
            $(document).on('change','input[name=wep_pick_mode]', toggleManual); toggleManual();
        });
    ");
});

/* =========================================================
 * Admin Pages: Dashboard
 * =======================================================*/
function wep_sf_page_dashboard() {
    if (!current_user_can('manage_options')) return;

    $q_count = wp_count_posts('wep_question')->publish ?? 0;
    $e_count = wp_count_posts('wep_exam')->publish ?? 0;
    global $wpdb; $r_count = (int)$wpdb->get_var("SELECT COUNT(*) FROM " . WEP_SF_TABLE);

    echo '<div class="wrap wep-wrap">';
    wep_sf_admin_header('WP Exam Pro', 'نسخه تک‌فایلی ' . WEP_SF_VER);

    echo '<div class="wep-card"><div class="wep-stats">';
    echo '<div class="wep-stat"><div class="num">'.(int)$q_count.'</div><div class="lbl">تعداد سوالات</div></div>';
    echo '<div class="wep-stat"><div class="num">'.(int)$e_count.'</div><div class="lbl">تعداد آزمون‌ها</div></div>';
    echo '<div class="wep-stat"><div class="num">'.(int)$r_count.'</div><div class="lbl">تعداد نتایج ثبت‌شده</div></div>';
    echo '</div></div>';

    echo '<div class="wep-card wep-inline">';
    echo '<a class="button button-primary" href="'.esc_url(admin_url('admin.php?page=wep-add-question')).'">افزودن سوال</a>';
    echo '<a class="button" href="'.esc_url(admin_url('admin.php?page=wep-add-exam')).'">افزودن آزمون</a>';
    echo '<a class="button" href="'.esc_url(admin_url('admin.php?page=wep-results')).'">مشاهده نتایج</a>';
    echo '</div></div>';
}

/* =========================================================
 * Admin Pages: Banks
 * =======================================================*/
function wep_sf_page_banks() {
    if (!current_user_can('manage_options')) return;

    if (isset($_POST['wep_add_bank']) && check_admin_referer('wep_bank_nonce')) {
        $name = sanitize_text_field($_POST['bank_name'] ?? '');
        if ($name) wp_insert_term($name, 'wep_question_bank');
    }
    if (isset($_POST['wep_edit_bank']) && check_admin_referer('wep_bank_nonce')) {
        $tid = intval($_POST['term_id'] ?? 0);
        $name = sanitize_text_field($_POST['bank_name'] ?? '');
        if ($tid && $name) wp_update_term($tid, 'wep_question_bank', ['name'=>$name]);
    }
    if (isset($_GET['delete_bank']) && check_admin_referer('wep_delete_bank_' . (int)$_GET['delete_bank'])) {
        wp_delete_term((int)$_GET['delete_bank'], 'wep_question_bank');
    }

    $terms = get_terms(['taxonomy'=>'wep_question_bank','hide_empty'=>false]);

    echo '<div class="wrap wep-wrap">';
    wep_sf_admin_header('مدیریت بانک‌های سوال');

    echo '<div class="wep-card"><form method="post" class="wep-inline">';
    wp_nonce_field('wep_bank_nonce');
    echo '<input class="wep-input" type="text" name="bank_name" placeholder="نام بانک">';
    echo '<button class="button button-primary" name="wep_add_bank" value="1">افزودن بانک</button>';
    echo '</form></div>';

    echo '<div class="wep-card"><div class="wep-table-wrap"><table class="wep-table"><thead><tr><th>ID</th><th>نام بانک</th><th>تعداد سوال</th><th>عملیات</th></tr></thead><tbody>';
    if (!is_wp_error($terms) && $terms) {
        foreach ($terms as $t) {
            $q = new WP_Query([
                'post_type' => 'wep_question',
                'post_status' => 'publish',
                'posts_per_page' => -1,
                'fields' => 'ids',
                'tax_query' => [[
                    'taxonomy' => 'wep_question_bank',
                    'field' => 'term_id',
                    'terms' => [$t->term_id]
                ]],
            ]);
            $count = (int)$q->found_posts;

            $del = wp_nonce_url(admin_url('admin.php?page=wep-banks&delete_bank='.$t->term_id), 'wep_delete_bank_'.$t->term_id);
            $view = admin_url('admin.php?page=wep-questions&bank='.$t->term_id);

            echo '<tr>';
            echo '<td>'.(int)$t->term_id.'</td>';
            echo '<td>
                <form method="post" class="wep-inline" style="justify-content:center">';
            wp_nonce_field('wep_bank_nonce');
            echo '<input type="hidden" name="term_id" value="'.(int)$t->term_id.'">
                  <input class="wep-input" style="max-width:280px" type="text" name="bank_name" value="'.esc_attr($t->name).'">
                  <button class="button" name="wep_edit_bank" value="1">ذخیره</button>
                </form>
            </td>';
            echo '<td><span class="wep-pill">'.(int)$count.'</span></td>';
            echo '<td class="wep-actions"><a class="button" href="'.esc_url($view).'">مشاهده سوالات</a><a class="button" href="'.esc_url($del).'" onclick="return confirm(\'حذف بانک؟\')">حذف</a></td>';
            echo '</tr>';
            wp_reset_postdata();
        }
    } else {
        echo '<tr><td colspan="4">بانکی ثبت نشده است.</td></tr>';
    }
    echo '</tbody></table></div></div></div>';
}

/* =========================================================
 * Admin Pages: Add/Edit Question
 * =======================================================*/
function wep_sf_page_add_question() {
    if (!current_user_can('manage_options')) return;

    $edit_id = isset($_GET['edit_question']) ? intval($_GET['edit_question']) : 0;
    $is_edit = $edit_id && get_post_type($edit_id) === 'wep_question';

    $meta = [
        'q_text_image'=>0,'q_main_image'=>0,'opt1'=>'','opt2'=>'','opt3'=>'','opt4'=>'',
        'correct'=>1,'explain_text'=>'','explain_image'=>0,'difficulty'=>1
    ];
    $title = '';
    $bank = 0;

    if ($is_edit) {
        $title = get_the_title($edit_id);
        $meta = array_merge($meta, wep_sf_get_q_meta($edit_id));
        $terms = wp_get_object_terms($edit_id, 'wep_question_bank', ['fields'=>'ids']);
        $bank = !is_wp_error($terms) && !empty($terms) ? (int)$terms[0] : 0;
    }

    echo '<div class="wrap wep-wrap">';
    wep_sf_admin_header($is_edit ? 'ویرایش سوال' : 'افزودن سوال');

    echo '<div class="wep-card">';
    echo '<input type="hidden" id="wep-question-id" value="'.(int)$edit_id.'">';
    echo '<div class="wep-grid">';
    echo '<div class="wep-col-6"><label>عنوان سوال</label><input class="wep-input" type="text" id="wep-q-title" value="'.esc_attr($title).'"></div>';
    echo '<div class="wep-col-3"><label>بانک سوال</label>'; wep_sf_bank_dropdown('bank', $bank, 'wep-q-bank'); echo '</div>';
    echo '<div class="wep-col-3"><label>درجه سختی (1-10)</label><input class="wep-input" type="number" id="wep-difficulty" min="1" max="10" value="'.(int)$meta['difficulty'].'"></div>';

    echo '<div class="wep-col-6"><label>متن گزینه 1</label><input class="wep-input" type="text" id="wep-opt1" value="'.esc_attr($meta['opt1']).'"></div>';
    echo '<div class="wep-col-6"><label>متن گزینه 2</label><input class="wep-input" type="text" id="wep-opt2" value="'.esc_attr($meta['opt2']).'"></div>';
    echo '<div class="wep-col-6"><label>متن گزینه 3</label><input class="wep-input" type="text" id="wep-opt3" value="'.esc_attr($meta['opt3']).'"></div>';
    echo '<div class="wep-col-6"><label>متن گزینه 4</label><input class="wep-input" type="text" id="wep-opt4" value="'.esc_attr($meta['opt4']).'"></div>';

    echo '<div class="wep-col-3"><label>گزینه صحیح</label><select class="wep-input" id="wep-correct">';
    for ($i=1;$i<=4;$i++) echo '<option value="'.$i.'" '.selected((int)$meta['correct'],$i,false).'>گزینه '.$i.'</option>';
    echo '</select></div>';

    echo '<div class="wep-col-12"><label>توضیح پاسخ</label><textarea id="wep-explain-text">'.esc_textarea($meta['explain_text']).'</textarea></div>';

    echo '<div class="wep-col-4"><label>تصویر کنار متن سوال (اختیاری)</label>
            <div class="wep-inline"><input class="wep-input" type="text" id="wep-q-text-image" value="'.(int)$meta['q_text_image'].'" readonly>
            <button class="button wep-pick-image" data-target="wep-q-text-image">انتخاب تصویر</button></div>
            <div id="wep-q-text-image-preview">'.($meta['q_text_image']?wp_get_attachment_image((int)$meta['q_text_image'],'thumbnail'):'' ).'</div>
          </div>';
    echo '<div class="wep-col-4"><label>تصویر اصلی سوال (اختیاری)</label>
            <div class="wep-inline"><input class="wep-input" type="text" id="wep-q-main-image" value="'.(int)$meta['q_main_image'].'" readonly>
            <button class="button wep-pick-image" data-target="wep-q-main-image">انتخاب تصویر</button></div>
            <div id="wep-q-main-image-preview">'.($meta['q_main_image']?wp_get_attachment_image((int)$meta['q_main_image'],'thumbnail'):'' ).'</div>
          </div>';
    echo '<div class="wep-col-4"><label>تصویر پاسخ تشریحی (اختیاری)</label>
            <div class="wep-inline"><input class="wep-input" type="text" id="wep-explain-image" value="'.(int)$meta['explain_image'].'" readonly>
            <button class="button wep-pick-image" data-target="wep-explain-image">انتخاب تصویر</button></div>
            <div id="wep-explain-image-preview">'.($meta['explain_image']?wp_get_attachment_image((int)$meta['explain_image'],'thumbnail'):'' ).'</div>
          </div>';
    echo '</div>';

    echo '<div class="wep-inline wep-mt">
            <button class="button button-primary" id="wep-save-question" data-edit="'.($is_edit?1:0).'">'.($is_edit?'ذخیره ویرایش':'ذخیره سوال').'</button>
            <input class="wep-input" type="text" id="wep-q-shortcode" readonly style="min-width:320px" value="'.($is_edit?esc_attr('[wep_question id="'.$edit_id.'"]'):'').'" placeholder="[wep_question id=\'...\']">
            <a class="button" href="'.esc_url(admin_url('admin.php?page=wep-questions')).'">لیست سوالات</a>
            <span id="wep-q-msg"></span>
          </div>';

    echo '</div></div>';
}

/* =========================================================
 * Admin Pages: Questions List
 * =======================================================*/
function wep_sf_page_questions_list() {
    if (!current_user_can('manage_options')) return;

    if (isset($_GET['wep_delete_question']) && check_admin_referer('wep_delete_question_' . (int)$_GET['wep_delete_question'])) {
        $qid = (int)$_GET['wep_delete_question'];
        if (get_post_type($qid) === 'wep_question') wp_delete_post($qid, true);
    }

    $bank = intval($_GET['bank'] ?? 0);
    $s = sanitize_text_field($_GET['s'] ?? '');

    $args = [
        'post_type' => 'wep_question',
        'post_status' => 'publish',
        'posts_per_page' => 200,
        's' => $s
    ];
    if ($bank) {
        $args['tax_query'] = [[
            'taxonomy' => 'wep_question_bank',
            'field' => 'term_id',
            'terms' => [$bank]
        ]];
    }
    $rows = get_posts($args);

    echo '<div class="wrap wep-wrap">';
    wep_sf_admin_header('لیست سوالات');

    echo '<div class="wep-card"><form method="get" class="wep-inline">
            <input type="hidden" name="page" value="wep-questions">';
    wep_sf_bank_dropdown('bank', $bank);
    echo '  <input class="wep-input" style="max-width:260px" type="text" name="s" value="'.esc_attr($s).'" placeholder="جستجوی سوال">
            '.get_submit_button('فیلتر','primary','',false).'
            <a class="button" href="'.esc_url(admin_url('admin.php?page=wep-add-question')).'">افزودن سوال</a>
          </form></div>';

    echo '<div class="wep-card"><div class="wep-table-wrap"><table class="wep-table"><thead><tr>
        <th>ID</th><th>عنوان</th><th>بانک</th><th>سختی</th><th>صحیح</th><th>عملیات</th>
    </tr></thead><tbody>';

    if ($rows) {
        foreach ($rows as $q) {
            $terms = wp_get_object_terms($q->ID, 'wep_question_bank');
            $bank_name = (!is_wp_error($terms) && !empty($terms)) ? $terms[0]->name : '-';
            $correct = (int)get_post_meta($q->ID, '_wep_correct', true);
            $difficulty = (int)get_post_meta($q->ID, '_wep_difficulty', true);

            $edit = admin_url('admin.php?page=wep-add-question&edit_question='.$q->ID);
            $del = wp_nonce_url(admin_url('admin.php?page=wep-questions&wep_delete_question='.$q->ID), 'wep_delete_question_'.$q->ID);

            echo '<tr>';
            echo '<td>'.(int)$q->ID.'</td>';
            echo '<td style="text-align:right">'.esc_html($q->post_title).'</td>';
            echo '<td>'.esc_html($bank_name).'</td>';
            echo '<td><span class="wep-pill">'.(int)$difficulty.'</span></td>';
            echo '<td>گزینه '.(int)$correct.'</td>';
            echo '<td class="wep-actions"><a class="button" href="'.esc_url($edit).'">ویرایش</a><a class="button" href="'.esc_url($del).'" onclick="return confirm(\'حذف سوال؟\')">حذف</a></td>';
            echo '</tr>';
        }
    } else {
        echo '<tr><td colspan="6">موردی یافت نشد.</td></tr>';
    }

    echo '</tbody></table></div></div></div>';
}

/* =========================================================
 * Admin Pages: Add/Edit Exam
 * =======================================================*/
function wep_sf_page_add_exam() {
    if (!current_user_can('manage_options')) return;

    $edit_id = isset($_GET['edit_exam']) ? intval($_GET['edit_exam']) : 0;
    $is_edit = $edit_id && get_post_type($edit_id) === 'wep_exam';

    $meta = [
        'bank'=>0,'image'=>0,'count'=>20,'time'=>30,'price'=>0,'pay_mode'=>'before',
        'show_key'=>1,'show_result'=>1,'pick_mode'=>'shuffle','manual_questions'=>[]
    ];
    $name = '';

    if ($is_edit) {
        $name = get_the_title($edit_id);
        $meta = array_merge($meta, wep_sf_get_exam_meta($edit_id));
        if (!is_array($meta['manual_questions'])) $meta['manual_questions'] = [];
    }

    echo '<div class="wrap wep-wrap">';
    wep_sf_admin_header($is_edit ? 'ویرایش آزمون' : 'افزودن آزمون');

    echo '<div class="wep-card">';
    echo '<input type="hidden" id="wep-exam-id" value="'.(int)$edit_id.'">';
    echo '<div class="wep-grid">';
    echo '<div class="wep-col-6"><label>نام آزمون</label><input class="wep-input" type="text" id="wep-e-name" value="'.esc_attr($name).'"></div>';
    echo '<div class="wep-col-3"><label>بانک سوال</label>'; wep_sf_bank_dropdown('bank', (int)$meta['bank'], 'wep-e-bank'); echo '</div>';
    echo '<div class="wep-col-3"><label>تعداد سوال</label><input class="wep-input" type="number" id="wep-e-count" min="1" value="'.(int)$meta['count'].'"></div>';

    echo '<div class="wep-col-3"><label>زمان (دقیقه)</label><input class="wep-input" type="number" id="wep-e-time" min="1" value="'.(int)$meta['time'].'"></div>';
    echo '<div class="wep-col-3"><label>قیمت</label><input class="wep-input" type="number" id="wep-e-price" step="0.01" min="0" value="'.esc_attr($meta['price']).'"></div>';
    echo '<div class="wep-col-3"><label>حالت پرداخت</label>
            <select class="wep-input" id="wep-e-pay-mode">
                <option value="before" '.selected($meta['pay_mode'],'before',false).'>قبل آزمون</option>
                <option value="after" '.selected($meta['pay_mode'],'after',false).'>بعد آزمون</option>
            </select>
          </div>';
    echo '<div class="wep-col-3"><label>تصویر آزمون</label>
            <div class="wep-inline"><input class="wep-input" type="text" id="wep-e-image" value="'.(int)$meta['image'].'" readonly>
            <button class="button wep-pick-image" data-target="wep-e-image">انتخاب تصویر</button></div>
            <div id="wep-e-image-preview">'.($meta['image']?wp_get_attachment_image((int)$meta['image'],'thumbnail'):'').'</div>
          </div>';

    echo '<div class="wep-col-12 wep-inline">
            <label><input type="checkbox" id="wep-e-show-key" '.checked((int)$meta['show_key'],1,false).'> نمایش پاسخنامه</label>
            <label><input type="checkbox" id="wep-e-show-result" '.checked((int)$meta['show_result'],1,false).'> نمایش نتیجه</label>
          </div>';

    echo '<div class="wep-col-12"><strong>نحوه برداشت سوالات:</strong> ';
    echo '<label style="display:inline-block;margin-inline-end:10px"><input type="radio" name="wep_pick_mode" value="shuffle" '.checked($meta['pick_mode'],'shuffle',false).'> تصادفی از بانک</label> ';
    echo '<label style="display:inline-block"><input type="radio" name="wep_pick_mode" value="manual" '.checked($meta['pick_mode'],'manual',false).'> انتخاب دستی سوالات</label>';
    echo '</div>';

    echo '<div class="wep-col-12 wep-manual-wrap" style="display:none">';
    echo '<div class="wep-search-box">
            <input class="wep-input" type="text" id="wep-search-q" placeholder="جستجوی سوال برای افزودن دستی...">
            <div id="wep-search-results" class="wep-search-results"></div>
          </div>';
    echo '<div id="wep-manual-list" class="wep-mt">';
    if (!empty($meta['manual_questions'])) {
        foreach ($meta['manual_questions'] as $qid) {
            $qid = (int)$qid; if (!$qid) continue;
            $t = get_the_title($qid); if (!$t) continue;
            echo '<span class="wep-pill wep-manual-item" data-id="'.$qid.'">#'.$qid.' - '.esc_html($t).' <button type="button" class="wep-remove-manual">×</button></span>';
        }
    }
    echo '</div></div>';
    echo '</div>';

    echo '<div class="wep-inline wep-mt">
            <button class="button button-primary" id="wep-save-exam" data-edit="'.($is_edit?1:0).'">'.($is_edit?'ذخیره ویرایش':'ذخیره آزمون').'</button>
            <input class="wep-input" type="text" id="wep-e-shortcode" readonly style="min-width:320px" value="'.($is_edit ? esc_attr('[wep_exam id="'.$edit_id.'"]') : '').'" placeholder="[wep_exam id=\'...\']">
            <a class="button" href="'.esc_url(admin_url('admin.php?page=wep-exams')).'">لیست آزمون‌ها</a>
            <span id="wep-e-msg"></span>
        </div>';

    echo '</div></div>';
}

/* =========================================================
 * Admin Pages: Exams List (View/Edit/Delete)
 * =======================================================*/
function wep_sf_page_exams_list() {
    if (!current_user_can('manage_options')) return;

    if (isset($_GET['wep_delete_exam']) && check_admin_referer('wep_delete_exam_' . (int)$_GET['wep_delete_exam'])) {
        $eid = (int)$_GET['wep_delete_exam'];
        if (get_post_type($eid) === 'wep_exam') wp_delete_post($eid, true);
    }

    $s = sanitize_text_field($_GET['s'] ?? '');
    $rows = get_posts([
        'post_type' => 'wep_exam',
        'post_status' => 'publish',
        'posts_per_page' => 200,
        's' => $s
    ]);

    echo '<div class="wrap wep-wrap">';
    wep_sf_admin_header('آزمون‌ها');

    echo '<div class="wep-card"><form method="get" class="wep-inline">
            <input type="hidden" name="page" value="wep-exams">
            <input class="wep-input" style="max-width:280px" type="text" name="s" value="'.esc_attr($s).'" placeholder="جستجوی آزمون">
            '.get_submit_button('فیلتر','primary','',false).'
            <a class="button" href="'.esc_url(admin_url('admin.php?page=wep-add-exam')).'">افزودن آزمون</a>
          </form></div>';

    echo '<div class="wep-card"><div class="wep-table-wrap"><table class="wep-table"><thead><tr>
        <th>ID</th><th>نام آزمون</th><th>بانک</th><th>تعداد</th><th>زمان</th><th>قیمت</th><th>شورتکد</th><th>عملیات</th>
    </tr></thead><tbody>';

    if ($rows) {
        foreach ($rows as $e) {
            $m = wep_sf_get_exam_meta($e->ID);

            $bank_name = '-';
            if (!empty($m['bank'])) {
                $t = get_term((int)$m['bank'], 'wep_question_bank');
                if ($t && !is_wp_error($t)) $bank_name = $t->name;
            }

            $edit = admin_url('admin.php?page=wep-add-exam&edit_exam='.$e->ID);
            $del = wp_nonce_url(admin_url('admin.php?page=wep-exams&wep_delete_exam='.$e->ID), 'wep_delete_exam_'.$e->ID);
            echo '<tr>';
            echo '<td>'.(int)$e->ID.'</td>';
            echo '<td>'.esc_html($e->post_title).'</td>';
            echo '<td>'.esc_html($bank_name).'</td>';
            echo '<td><span class="wep-pill">'.(int)$m['count'].'</span></td>';
            echo '<td>'.(int)$m['time'].' دقیقه</td>';
            echo '<td>'.esc_html($m['price']).'</td>';
            echo '<td><code>[wep_exam id="'.(int)$e->ID.'"]</code></td>';
            echo '<td class="wep-actions"><a class="button" href="'.esc_url($edit).'">ویرایش</a><a class="button" href="'.esc_url($del).'" onclick="return confirm(\'حذف آزمون؟\')">حذف</a></td>';
            echo '</tr>';
        }
    } else {
        echo '<tr><td colspan="8">آزمونی یافت نشد.</td></tr>';
    }

    echo '</tbody></table></div></div></div>';
}

/* =========================================================
 * Admin: Results / Settings
 * =======================================================*/
function wep_sf_page_results() {
    if (!current_user_can('manage_options')) {
        wp_die('Access denied');
    }

    global $wpdb;
    $table = $wpdb->prefix . 'wep_results';

    // -----------------------------
    // 1) حذف تکی (GET)
    // -----------------------------
    if (isset($_GET['wep_action']) && $_GET['wep_action'] === 'delete' && isset($_GET['id'])) {
        $id = (int) $_GET['id'];
        if ($id > 0) {
            check_admin_referer('wep_sf_delete_result_' . $id);
            $wpdb->delete($table, array('id' => $id), array('%d'));

            wp_safe_redirect(add_query_arg(array(
                'page'    => 'wep-results',
                'deleted' => 1
            ), admin_url('admin.php')));
            exit;
        }
    }

    // -----------------------------
    // 2) حذف گروهی (POST)
    // -----------------------------
    if (
        isset($_POST['wep_sf_bulk_delete']) &&
        isset($_POST['wep_sf_bulk_nonce']) &&
        wp_verify_nonce($_POST['wep_sf_bulk_nonce'], 'wep_sf_bulk_delete_results')
    ) {
        $ids = isset($_POST['result_ids']) ? (array) $_POST['result_ids'] : array();
        $ids = array_map('intval', $ids);
        $ids = array_filter($ids);

        $deleted_count = 0;
        if (!empty($ids)) {
            $placeholders = implode(',', array_fill(0, count($ids), '%d'));
            $sql = "DELETE FROM {$table} WHERE id IN ($placeholders)";
            $prepared = $wpdb->prepare($sql, $ids);
            $wpdb->query($prepared);
            $deleted_count = count($ids);
        }

        wp_safe_redirect(add_query_arg(array(
            'page'         => 'wep-results',
            'bulk_deleted' => $deleted_count
        ), admin_url('admin.php')));
        exit;
    }

    // -----------------------------
    // 3) فیلتر آزمون (اختیاری)
    // -----------------------------
    $exam_filter = isset($_GET['exam_id']) ? (int) $_GET['exam_id'] : 0;

    $where = "1=1";
    $params = array();
    if ($exam_filter > 0) {
        $where .= " AND exam_id = %d";
        $params[] = $exam_filter;
    }

    $sql = "SELECT * FROM {$table} WHERE {$where} ORDER BY id DESC";
    if (!empty($params)) {
        $sql = $wpdb->prepare($sql, $params);
    }
    $results = $wpdb->get_results($sql);

    // لیست آزمون‌ها برای فیلتر
    $exams = get_posts(array(
        'post_type'      => 'wep_exam',
        'post_status'    => 'publish',
        'numberposts'    => -1,
        'orderby'        => 'date',
        'order'          => 'DESC',
        'fields'         => 'ids',
        'no_found_rows'  => true,
    ));

    echo '<div class="wrap">';
    echo '<h1>نتایج آزمون</h1>';

    // -----------------------------
    // 4) نوتیفیکیشن‌ها
    // -----------------------------
    if (isset($_GET['deleted']) && (int)$_GET['deleted'] === 1) {
        echo '<div class="notice notice-success is-dismissible"><p>نتیجه با موفقیت حذف شد.</p></div>';
    }
    if (isset($_GET['bulk_deleted'])) {
        $n = (int) $_GET['bulk_deleted'];
        echo '<div class="notice notice-success is-dismissible"><p>تعداد '.$n.' نتیجه حذف شد.</p></div>';
    }

    // -----------------------------
    // 5) فرم فیلتر
    // -----------------------------
    echo '<form method="get" style="margin:12px 0 16px;">';
    echo '<input type="hidden" name="page" value="wep-results" />';
    echo '<select name="exam_id">';
    echo '<option value="0">همه آزمون‌ها</option>';
    foreach ($exams as $eid) {
        echo '<option value="'.(int)$eid.'" '.selected($exam_filter, $eid, false).'>'.esc_html(get_the_title($eid)).' (#'.(int)$eid.')</option>';
    }
    echo '</select> ';
    echo '<button class="button">فیلتر</button>';
    echo '</form>';

    // -----------------------------
    // 6) جدول + حذف گروهی
    // -----------------------------
    echo '<form method="post">';
    wp_nonce_field('wep_sf_bulk_delete_results', 'wep_sf_bulk_nonce');

    echo '<p>';
    echo '<button type="submit" name="wep_sf_bulk_delete" class="button button-secondary" onclick="return confirm(\'نتایج انتخاب‌شده حذف شوند؟\');">حذف انتخاب‌شده‌ها</button>';
    echo '</p>';

    echo '<table class="widefat striped">';
    echo '<thead>';
    echo '<tr>';
    echo '<th style="width:36px;"><input type="checkbox" id="wep-check-all"></th>';
    echo '<th>ID</th>';
    echo '<th>آزمون</th>';
    echo '<th>کاربر</th>';
    echo '<th>موبایل</th>';
    echo '<th>تعداد سوال</th>';
    echo '<th>درست</th>';
    echo '<th>درصد</th>';
    echo '<th>رتبه</th>';
    echo '<th>وضعیت</th>';
    echo '<th>پرداخت</th>';
    echo '<th>تاریخ</th>';
    echo '<th>عملیات</th>';
    echo '</tr>';
    echo '</thead><tbody>';

    if (!empty($results)) {
        foreach ($results as $r) {
            $exam_title = $r->exam_id ? get_the_title((int)$r->exam_id) : '-';

            $del_url = wp_nonce_url(
                add_query_arg(array(
                    'page'       => 'wep-results',
                    'wep_action' => 'delete',
                    'id'         => (int)$r->id
                ), admin_url('admin.php')),
                'wep_sf_delete_result_' . (int)$r->id
            );

            echo '<tr>';
            echo '<td><input type="checkbox" name="result_ids[]" value="'.(int)$r->id.'"></td>';
            echo '<td>'.(int)$r->id.'</td>';
            echo '<td>'.esc_html($exam_title).' (#'.(int)$r->exam_id.')</td>';
            echo '<td>'.esc_html($r->user_name).'</td>';
            echo '<td>'.esc_html($r->phone).'</td>';
            echo '<td>'.(int)$r->total_questions.'</td>';
            echo '<td>'.(int)$r->correct_answers.'</td>';
            echo '<td>'.esc_html($r->percentage).'%</td>';
            echo '<td>'.(int)$r->rank_no.'</td>';
            echo '<td>'.esc_html($r->status).'</td>';
            echo '<td>'.((int)$r->paid ? 'پرداخت‌شده' : 'پرداخت‌نشده').'</td>';
            echo '<td>'.esc_html($r->created_at).'</td>';
            echo '<td><a class="button button-small" href="'.esc_url($del_url).'" onclick="return confirm(\'این نتیجه حذف شود؟\');">حذف</a></td>';
            echo '</tr>';
        }
    } else {
        echo '<tr><td colspan="13">موردی یافت نشد.</td></tr>';
    }

    echo '</tbody></table>';
    echo '</form>';

    // -----------------------------
    // 7) اسکریپت انتخاب همه
    // -----------------------------
    echo "<script>
    (function(){
        const all = document.getElementById('wep-check-all');
        if(!all) return;
        all.addEventListener('change', function(){
            document.querySelectorAll('input[name=\"result_ids[]\"]').forEach(function(ch){
                ch.checked = all.checked;
            });
        });
    })();
    </script>";

    echo '</div>';
}
function wep_sf_page_settings() {
    if (!current_user_can('manage_options')) return;
    if (isset($_POST['wep_save_settings']) && check_admin_referer('wep_sf_settings_nonce')) {
        update_option('wep_sf_grid_rows', max(1, intval($_POST['wep_sf_grid_rows'] ?? 2)));
        update_option('wep_sf_grid_cols', max(1, intval($_POST['wep_sf_grid_cols'] ?? 4)));
        echo '<div class="updated notice"><p>ذخیره شد.</p></div>';
    }
    $rows = (int)get_option('wep_sf_grid_rows', 2);
    $cols = (int)get_option('wep_sf_grid_cols', 4);

    echo '<div class="wrap wep-wrap">';
    wep_sf_admin_header('تنظیمات');

    echo '<div class="wep-card">';
    echo '<h3 style="margin-top:0">شورتکدها</h3><ul>
        <li><code>[wep_exam id="123"]</code></li>
        <li><code>[wep_exam_grid rows="2" cols="4"]</code></li>
        <li><code>[wep_my_attempts]</code></li>
        <li><code>[wep_leaderboard]</code></li>
    </ul><hr>';
    echo '<form method="post">';
    wp_nonce_field('wep_sf_settings_nonce');
    echo '<div class="wep-inline"><label style="margin:0">Rows</label><input class="wep-input" style="max-width:90px" type="number" name="wep_sf_grid_rows" value="'.esc_attr($rows).'" min="1">';
    echo '<label style="margin:0">Cols</label><input class="wep-input" style="max-width:90px" type="number" name="wep_sf_grid_cols" value="'.esc_attr($cols).'" min="1">';
    submit_button('ذخیره تنظیمات', 'primary', 'wep_save_settings', false);
    echo '</div></form></div></div>';
}

/* =========================================================
 * AJAX Admin: Create/Update Question / Search / Create/Update Exam
 * =======================================================*/
add_action('wp_ajax_wep_sf_save_question', function () {
    check_ajax_referer('wep_sf_admin_nonce', 'nonce');
    if (!current_user_can('manage_options')) wp_send_json_error('Unauthorized');

    $title = sanitize_text_field($_POST['title'] ?? '');
    $bank = intval($_POST['bank'] ?? 0);
    if (!$title) wp_send_json_error('عنوان سوال الزامی است.');

    $post_id = wp_insert_post([
        'post_type' => 'wep_question',
        'post_status' => 'publish',
        'post_title' => $title
    ], true);
    if (is_wp_error($post_id)) wp_send_json_error($post_id->get_error_message());

    if ($bank) wp_set_object_terms($post_id, [$bank], 'wep_question_bank', false);

    update_post_meta($post_id, '_wep_q_text_image', intval($_POST['q_text_image'] ?? 0));
    update_post_meta($post_id, '_wep_q_main_image', intval($_POST['q_main_image'] ?? 0));
    update_post_meta($post_id, '_wep_opt_1', sanitize_text_field($_POST['opt1'] ?? ''));
    update_post_meta($post_id, '_wep_opt_2', sanitize_text_field($_POST['opt2'] ?? ''));
    update_post_meta($post_id, '_wep_opt_3', sanitize_text_field($_POST['opt3'] ?? ''));
    update_post_meta($post_id, '_wep_opt_4', sanitize_text_field($_POST['opt4'] ?? ''));
    update_post_meta($post_id, '_wep_correct', min(4, max(1, intval($_POST['correct'] ?? 1))));
    update_post_meta($post_id, '_wep_explain_text', wp_kses_post($_POST['explain_text'] ?? ''));
    update_post_meta($post_id, '_wep_explain_image', intval($_POST['explain_image'] ?? 0));
    update_post_meta($post_id, '_wep_difficulty', min(10, max(1, intval($_POST['difficulty'] ?? 1))));

    wp_send_json_success(['id'=>$post_id,'title'=>get_the_title($post_id)]);
});

add_action('wp_ajax_wep_sf_update_question', function () {
    check_ajax_referer('wep_sf_admin_nonce', 'nonce');
    if (!current_user_can('manage_options')) wp_send_json_error('Unauthorized');

    $qid = intval($_POST['question_id'] ?? 0);
    if (!$qid || get_post_type($qid) !== 'wep_question') wp_send_json_error('سوال نامعتبر است.');

    $title = sanitize_text_field($_POST['title'] ?? '');
    $bank = intval($_POST['bank'] ?? 0);
    if (!$title) wp_send_json_error('عنوان سوال الزامی است.');

    $up = wp_update_post(['ID'=>$qid,'post_title'=>$title], true);
    if (is_wp_error($up)) wp_send_json_error($up->get_error_message());

    wp_set_object_terms($qid, $bank ? [$bank] : [], 'wep_question_bank', false);

    update_post_meta($qid, '_wep_q_text_image', intval($_POST['q_text_image'] ?? 0));
    update_post_meta($qid, '_wep_q_main_image', intval($_POST['q_main_image'] ?? 0));
    update_post_meta($qid, '_wep_opt_1', sanitize_text_field($_POST['opt1'] ?? ''));
    update_post_meta($qid, '_wep_opt_2', sanitize_text_field($_POST['opt2'] ?? ''));
    update_post_meta($qid, '_wep_opt_3', sanitize_text_field($_POST['opt3'] ?? ''));
    update_post_meta($qid, '_wep_opt_4', sanitize_text_field($_POST['opt4'] ?? ''));
    update_post_meta($qid, '_wep_correct', min(4, max(1, intval($_POST['correct'] ?? 1))));
    update_post_meta($qid, '_wep_explain_text', wp_kses_post($_POST['explain_text'] ?? ''));
    update_post_meta($qid, '_wep_explain_image', intval($_POST['explain_image'] ?? 0));
    update_post_meta($qid, '_wep_difficulty', min(10, max(1, intval($_POST['difficulty'] ?? 1))));

    wp_send_json_success(['id'=>$qid,'title'=>get_the_title($qid)]);
});

add_action('wp_ajax_wep_sf_search_questions', function () {
    check_ajax_referer('wep_sf_admin_nonce', 'nonce');
    if (!current_user_can('manage_options')) wp_send_json_error('Unauthorized');

    $q = sanitize_text_field($_POST['q'] ?? '');
    $bank = intval($_POST['bank'] ?? 0);

    $args = [
        'post_type' => 'wep_question',
        'post_status' => 'publish',
        'posts_per_page' => 50,
        's' => $q,
    ];
    if ($bank) {
        $args['tax_query'] = [[
            'taxonomy' => 'wep_question_bank',
            'field' => 'term_id',
            'terms' => [$bank]
        ]];
    }

    $posts = get_posts($args);
    $out = [];
    foreach ($posts as $p) $out[] = ['id'=>$p->ID,'title'=>$p->post_title];
    wp_send_json_success($out);
});

add_action('wp_ajax_wep_sf_save_exam', function () {
    check_ajax_referer('wep_sf_admin_nonce', 'nonce');
    if (!current_user_can('manage_options')) wp_send_json_error('Unauthorized');

    $name = sanitize_text_field($_POST['name'] ?? '');
    if (!$name) wp_send_json_error('نام آزمون الزامی است.');

    $exam_id = wp_insert_post([
        'post_type' => 'wep_exam',
        'post_status' => 'publish',
        'post_title' => $name
    ], true);
    if (is_wp_error($exam_id)) wp_send_json_error($exam_id->get_error_message());

    $manual = isset($_POST['manual_questions']) ? (array)$_POST['manual_questions'] : [];
    $manual = array_values(array_unique(array_map('intval', $manual)));

    update_post_meta($exam_id, '_wep_bank', intval($_POST['bank'] ?? 0));
    update_post_meta($exam_id, '_wep_image', intval($_POST['image'] ?? 0));
    update_post_meta($exam_id, '_wep_count', max(1, intval($_POST['count'] ?? 1)));
    update_post_meta($exam_id, '_wep_time', max(1, intval($_POST['time'] ?? 1)));
    update_post_meta($exam_id, '_wep_price', max(0, floatval($_POST['price'] ?? 0)));
    update_post_meta($exam_id, '_wep_pay_mode', in_array($_POST['pay_mode'] ?? 'before', ['before','after'], true) ? $_POST['pay_mode'] : 'before');
    update_post_meta($exam_id, '_wep_show_key', intval($_POST['show_key'] ?? 0) ? 1 : 0);
    update_post_meta($exam_id, '_wep_show_result', intval($_POST['show_result'] ?? 1) ? 1 : 0);
    update_post_meta($exam_id, '_wep_pick_mode', ($_POST['pick_mode'] ?? 'shuffle') === 'manual' ? 'manual' : 'shuffle');
    update_post_meta($exam_id, '_wep_manual_questions', $manual);

    wp_send_json_success(['exam_id'=>$exam_id,'shortcode'=>'[wep_exam id="'.$exam_id.'"]']);
});

add_action('wp_ajax_wep_sf_update_exam', function () {
    check_ajax_referer('wep_sf_admin_nonce', 'nonce');
    if (!current_user_can('manage_options')) wp_send_json_error('Unauthorized');

    $exam_id = intval($_POST['exam_id'] ?? 0);
    if (!$exam_id || get_post_type($exam_id) !== 'wep_exam') wp_send_json_error('آزمون نامعتبر است.');

    $name = sanitize_text_field($_POST['name'] ?? '');
    if (!$name) wp_send_json_error('نام آزمون الزامی است.');

    $up = wp_update_post(['ID'=>$exam_id,'post_title'=>$name], true);
    if (is_wp_error($up)) wp_send_json_error($up->get_error_message());

    $manual = isset($_POST['manual_questions']) ? (array)$_POST['manual_questions'] : [];
    $manual = array_values(array_unique(array_map('intval', $manual)));

    update_post_meta($exam_id, '_wep_bank', intval($_POST['bank'] ?? 0));
    update_post_meta($exam_id, '_wep_image', intval($_POST['image'] ?? 0));
    update_post_meta($exam_id, '_wep_count', max(1, intval($_POST['count'] ?? 1)));
    update_post_meta($exam_id, '_wep_time', max(1, intval($_POST['time'] ?? 1)));
    update_post_meta($exam_id, '_wep_price', max(0, floatval($_POST['price'] ?? 0)));
    update_post_meta($exam_id, '_wep_pay_mode', in_array($_POST['pay_mode'] ?? 'before', ['before','after'], true) ? $_POST['pay_mode'] : 'before');
    update_post_meta($exam_id, '_wep_show_key', intval($_POST['show_key'] ?? 0) ? 1 : 0);
    update_post_meta($exam_id, '_wep_show_result', intval($_POST['show_result'] ?? 1) ? 1 : 0);
    update_post_meta($exam_id, '_wep_pick_mode', ($_POST['pick_mode'] ?? 'shuffle') === 'manual' ? 'manual' : 'shuffle');
    update_post_meta($exam_id, '_wep_manual_questions', $manual);

    wp_send_json_success(['exam_id'=>$exam_id,'shortcode'=>'[wep_exam id="'.$exam_id.'"]']);
});

/* =========================================================
 * Front Assets
 * =======================================================*/
add_action('wp_enqueue_scripts', function () {
    wp_register_style('wep-sf-front', false);
    wp_enqueue_style('wep-sf-front');
    wp_add_inline_style('wep-sf-front', "
        .wep-front-wrap{max-width:1100px;margin:20px auto}
        .wep-grid{display:grid;gap:16px}
        .wep-card{border:1px solid #e5e7eb;border-radius:14px;padding:14px;background:#fff}
        .wep-btn{background:#111827;color:#fff;border:none;padding:10px 14px;border-radius:10px;cursor:pointer}
        .wep-opt{display:block;border:1px solid #e5e7eb;border-radius:10px;padding:10px;margin:8px 0;cursor:pointer}
        .wep-pill{display:inline-block;background:#f3f4f6;border-radius:999px;padding:4px 8px}
        .wep-table{width:100%;border-collapse:collapse}
        .wep-table th,.wep-table td{border:1px solid #e5e7eb;padding:8px;text-align:center}
    ");

    wp_register_script('wep-sf-front', false, ['jquery'], WEP_SF_VER, true);
    wp_enqueue_script('wep-sf-front');
    wp_localize_script('wep-sf-front', 'wepFront', [
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'nonce'   => wp_create_nonce('wep_sf_front_nonce'),
    ]);
    wp_add_inline_script('wep-sf-front', "
        jQuery(function($){
            function startTimer(box, minutes){
                let sec = parseInt(minutes,10) * 60;
                const el = box.find('.wep-timer');
                const t = setInterval(function(){
                    sec--;
                    const m = Math.floor(sec/60), s = sec%60;
                    el.text((m<10?'0':'')+m+':'+(s<10?'0':'')+s);
                    if(sec<=0){ clearInterval(t); box.find('.wep-submit-exam').trigger('click'); }
                },1000);
            }

            $('.wep-exam-box').each(function(){ startTimer($(this), parseInt($(this).data('time'),10)||1); });

            $(document).on('click','.wep-submit-exam', function(e){
                e.preventDefault();
                const box = $(this).closest('.wep-exam-box');
                const examId = box.data('exam');
                const answers = {};
                box.find('input[type=radio]:checked').each(function(){
                    answers[$(this).attr('name').replace('q_','')] = $(this).val();
                });
                const phone = box.find('.wep-phone').val() || '';
                $.post(wepFront.ajaxUrl, {
                    action:'wep_sf_submit_exam',
                    nonce:wepFront.nonce,
                    exam_id:examId,
                    answers:answers,
                    phone:phone
                }, function(res){
                    if(!res.success){ alert(res.data||'خطا'); return; }
                    box.find('.wep-result').html(res.data.html);
                });
            });
        });
    ");
});

/* =========================================================
 * Exam Helpers / Submit
 * =======================================================*/
function wep_sf_get_exam_questions($exam_id) {
    $count = max(1, intval(get_post_meta($exam_id, '_wep_count', true)));
    $bank = intval(get_post_meta($exam_id, '_wep_bank', true));
    $pick_mode = get_post_meta($exam_id, '_wep_pick_mode', true) ?: 'shuffle';

    if ($pick_mode === 'manual') {
        $manual = get_post_meta($exam_id, '_wep_manual_questions', true);
        if (!is_array($manual)) $manual = [];
        $manual = array_values(array_filter(array_map('intval', $manual)));
        if (!$manual) return [];
        return get_posts([
            'post_type'=>'wep_question','post_status'=>'publish','post__in'=>$manual,
            'posts_per_page'=>$count,'orderby'=>'post__in'
        ]);
    }

    $args = [
        'post_type' => 'wep_question',
        'post_status' => 'publish',
        'posts_per_page' => $count,
        'orderby' => 'rand'
    ];
    if ($bank) {
        $args['tax_query'] = [[
            'taxonomy' => 'wep_question_bank',
            'field' => 'term_id',
            'terms' => [$bank]
        ]];
    }
    return get_posts($args);
}

function wep_sf_calc_rank($exam_id, $percentage, $correct) {
    global $wpdb;
    $table = WEP_SF_TABLE;
    $higher = $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$table} WHERE exam_id=%d AND (percentage>%f OR (percentage=%f AND correct_answers>%d))",
        $exam_id, $percentage, $percentage, $correct
    ));
    return intval($higher) + 1;
}

add_action('wp_ajax_wep_sf_submit_exam', 'wep_sf_submit_exam');
add_action('wp_ajax_nopriv_wep_sf_submit_exam', 'wep_sf_submit_exam');
function wep_sf_submit_exam() {
    check_ajax_referer('wep_sf_front_nonce', 'nonce');

    $exam_id = intval($_POST['exam_id'] ?? 0);
    if (!$exam_id || get_post_type($exam_id) !== 'wep_exam') wp_send_json_error('آزمون نامعتبر است.');

    $answers = isset($_POST['answers']) ? (array)$_POST['answers'] : [];
    $phone = sanitize_text_field($_POST['phone'] ?? '');
    $questions = wep_sf_get_exam_questions($exam_id);
    if (!$questions) wp_send_json_error('سوالی برای این آزمون یافت نشد.');

    $total = count($questions);
    $correct = 0;
    $detail = [];
    foreach ($questions as $q) {
        $qid = $q->ID;
        $right = intval(get_post_meta($qid, '_wep_correct', true));
        $user = intval($answers[$qid] ?? 0);
        if ($user === $right) $correct++;
        $detail[$qid] = ['user'=>$user,'right'=>$right];
    }

    $percentage = $total ? round(($correct / $total) * 100, 2) : 0;
    $status = $percentage >= 50 ? 'passed' : 'failed';
    $rank = wep_sf_calc_rank($exam_id, $percentage, $correct);
    $user_id = get_current_user_id();
    $user_name = $user_id ? wp_get_current_user()->display_name : 'guest';

    global $wpdb;
    $wpdb->insert(WEP_SF_TABLE, [
        'exam_id'=>$exam_id,'user_id'=>$user_id,'user_name'=>$user_name,'phone'=>$phone,
        'total_questions'=>$total,'correct_answers'=>$correct,'percentage'=>$percentage,
        'rank_no'=>$rank,'status'=>$status,'paid'=>1,
        'payment_mode'=>get_post_meta($exam_id, '_wep_pay_mode', true) ?: 'before',
        'started_at'=>current_time('mysql'),'finished_at'=>current_time('mysql'),
        'answers'=>wp_json_encode($detail, JSON_UNESCAPED_UNICODE),
    ], ['%d','%d','%s','%s','%d','%d','%f','%d','%s','%d','%s','%s','%s','%s']);

    $show_result = (int)get_post_meta($exam_id, '_wep_show_result', true);
    $show_key = (int)get_post_meta($exam_id, '_wep_show_key', true);

    ob_start();
    echo '<div class="wep-card"><h3>نتیجه آزمون</h3>';
    if ($show_result) {
        echo '<p><span class="wep-pill">درصد: '.esc_html($percentage).'%</span> ';
        echo '<span class="wep-pill">صحیح: '.esc_html($correct).' / '.esc_html($total).'</span> ';
        echo '<span class="wep-pill">رتبه: '.esc_html($rank).'</span> ';
        echo '<span class="wep-pill">وضعیت: '.esc_html($status).'</span></p>';
    }
    if ($show_key) {
        echo '<hr><h4>پاسخنامه</h4>';
        foreach ($questions as $q) {
            $qid = $q->ID;
            $right = (int)get_post_meta($qid, '_wep_correct', true);
            $exp = wp_kses_post(get_post_meta($qid, '_wep_explain_text', true));
            echo '<div style="margin:8px 0;padding:8px;border:1px dashed #ddd;border-radius:8px">';
            echo '<strong>'.esc_html($q->post_title).'</strong><br>پاسخ صحیح: گزینه '.(int)$right;
            if ($exp) echo '<div class="wep-muted">'.$exp.'</div>';
            echo '</div>';
        }
    }
    echo '</div>';
    wp_send_json_success(['html'=>ob_get_clean()]);
}

/* =========================================================
 * Shortcodes
 * =======================================================*/
add_shortcode('wep_exam', function ($atts) {
    $atts = shortcode_atts(['id'=>0], $atts);
    $exam_id = (int)$atts['id'];
    if (!$exam_id || get_post_type($exam_id) !== 'wep_exam') return 'آزمون معتبر نیست.';

    $title = get_the_title($exam_id);
    $img_id = (int)get_post_meta($exam_id, '_wep_image', true);
    $img = $img_id ? wp_get_attachment_image_url($img_id, 'medium') : '';
    $price = (float)get_post_meta($exam_id, '_wep_price', true);
    $time = (int)get_post_meta($exam_id, '_wep_time', true);
    $questions = wep_sf_get_exam_questions($exam_id);
    if (!$questions) return 'سوالی برای آزمون تنظیم نشده است.';

    ob_start(); ?>
    <div class="wep-front-wrap">
        <div class="wep-card wep-exam-box" data-exam="<?php echo (int)$exam_id; ?>" data-time="<?php echo (int)$time; ?>">
            <h2><?php echo esc_html($title); ?></h2>
            <?php if ($img): ?><p><img src="<?php echo esc_url($img); ?>" style="max-width:240px;border-radius:10px"></p><?php endif; ?>
            <p>
                <span class="wep-pill">قیمت: <?php echo esc_html($price); ?></span>
                <span class="wep-pill">زمان: <?php echo (int)$time; ?> دقیقه</span>
                <span class="wep-pill">تایمر: <b class="wep-timer">--:--</b></span>
            </p>
            <p><input type="text" class="wep-phone" placeholder="شماره تماس"></p>
            <hr>
            <?php foreach ($questions as $i => $q):
                $qid = (int)$q->ID;
                $text_img = (int)get_post_meta($qid, '_wep_q_text_image', true);
                $main_img = (int)get_post_meta($qid, '_wep_q_main_image', true);
                $opt1 = get_post_meta($qid, '_wep_opt_1', true);
                $opt2 = get_post_meta($qid, '_wep_opt_2', true);
                $opt3 = get_post_meta($qid, '_wep_opt_3', true);
                $opt4 = get_post_meta($qid, '_wep_opt_4', true);
            ?>
            <div class="wep-card">
                <strong><?php echo esc_html(($i+1).') '.$q->post_title); ?></strong>
                <?php if ($text_img): ?><div><img src="<?php echo esc_url(wp_get_attachment_image_url($text_img, 'medium')); ?>" style="max-width:220px"></div><?php endif; ?>
                <?php if ($main_img): ?><div><img src="<?php echo esc_url(wp_get_attachment_image_url($main_img, 'large')); ?>" style="max-width:100%"></div><?php endif; ?>

                <label class="wep-opt"><input type="radio" name="q_<?php echo $qid; ?>" value="1"> <?php echo esc_html($opt1); ?></label>
                <label class="wep-opt"><input type="radio" name="q_<?php echo $qid; ?>" value="2"> <?php echo esc_html($opt2); ?></label>
                <label class="wep-opt"><input type="radio" name="q_<?php echo $qid; ?>" value="3"> <?php echo esc_html($opt3); ?></label>
                <label class="wep-opt"><input type="radio" name="q_<?php echo $qid; ?>" value="4"> <?php echo esc_html($opt4); ?></label>
            </div>
            <?php endforeach; ?>

            <button class="wep-btn wep-submit-exam">ثبت آزمون</button>
            <div class="wep-result" style="margin-top:12px"></div>
        </div>
    </div>
    <?php
    return ob_get_clean();
});

add_shortcode('wep_exam_grid', function ($atts) {
    $rows_def = (int)get_option('wep_sf_grid_rows', 2);
    $cols_def = (int)get_option('wep_sf_grid_cols', 4);
    $atts = shortcode_atts(['rows'=>$rows_def,'cols'=>$cols_def], $atts);
    $rows = max(1, (int)$atts['rows']);
    $cols = max(1, (int)$atts['cols']);
    $limit = $rows * $cols;

    $exams = get_posts([
        'post_type'=>'wep_exam',
        'post_status'=>'publish',
        'posts_per_page'=>$limit
    ]);

    ob_start();
    echo '<div class="wep-front-wrap"><div class="wep-grid" style="grid-template-columns:repeat('.$cols.',minmax(0,1fr))">';
    foreach ($exams as $e) {
        $img_id = (int)get_post_meta($e->ID, '_wep_image', true);
        $img = $img_id ? wp_get_attachment_image_url($img_id, 'medium') : '';
        $price = (float)get_post_meta($e->ID, '_wep_price', true);
        echo '<div class="wep-card">';
        if ($img) echo '<img src="'.esc_url($img).'" style="width:100%;height:170px;object-fit:cover;border-radius:10px">';
        echo '<h3>'.esc_html($e->post_title).'</h3>';
        echo '<p class="wep-pill">قیمت: '.esc_html($price).'</p><br>';
        echo '<code>[wep_exam id="'.(int)$e->ID.'"]</code>';
        echo '</div>';
    }
    echo '</div></div>';
    return ob_get_clean();
});

add_shortcode('wep_my_attempts', function () {
    if (!is_user_logged_in()) return 'برای مشاهده تلاش‌ها وارد شوید.';
    global $wpdb;
    $uid = get_current_user_id();
    $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM ".WEP_SF_TABLE." WHERE user_id=%d ORDER BY created_at DESC", $uid));

    ob_start();
    echo '<div class="wep-front-wrap"><div class="wep-card"><h3>تلاش‌های من</h3>';
    echo '<table class="wep-table"><thead><tr><th>آزمون</th><th>درصد</th><th>صحیح</th><th>رتبه</th><th>وضعیت</th><th>تاریخ</th></tr></thead><tbody>';
    if ($rows) foreach ($rows as $r) {
        echo '<tr><td>'.esc_html(get_the_title($r->exam_id)).'</td><td>'.esc_html($r->percentage).'%</td><td>'.(int)$r->correct_answers.'/'.(int)$r->total_questions.'</td><td>'.(int)$r->rank_no.'</td><td>'.esc_html($r->status).'</td><td>'.esc_html($r->created_at).'</td></tr>';
    } else echo '<tr><td colspan="6">تلاشی ثبت نشده.</td></tr>';
    echo '</tbody></table></div></div>';
    return ob_get_clean();
});

add_shortcode('wep_leaderboard', function () {
    global $wpdb;
    $rows = $wpdb->get_results("SELECT user_name, phone, percentage, correct_answers, rank_no, exam_id FROM ".WEP_SF_TABLE." ORDER BY percentage DESC, correct_answers DESC, created_at ASC LIMIT 200");

    ob_start();
    echo '<div class="wep-front-wrap"><div class="wep-card"><h3>رتبه‌بندی کاربران</h3>';
    echo '<table class="wep-table"><thead><tr><th>آزمون</th><th>نام کاربری</th><th>شماره تماس</th><th>درصد</th><th>تعداد صحیح</th><th>رتبه</th></tr></thead><tbody>';
    if ($rows) foreach ($rows as $r) {
        echo '<tr><td>'.esc_html(get_the_title($r->exam_id)).'</td><td>'.esc_html($r->user_name).'</td><td>'.esc_html($r->phone).'</td><td>'.esc_html($r->percentage).'%</td><td>'.(int)$r->correct_answers.'</td><td>'.(int)$r->rank_no.'</td></tr>';
    } else echo '<tr><td colspan="6">داده‌ای موجود نیست.</td></tr>';
    echo '</tbody></table></div></div>';
    return ob_get_clean();
});

<?php
/**
 * Inferium: indexado al publicar (4/12/2026, aprobado por Ernesto).
 * Se despliega en wp-content/novamira-sandbox/inferium-indexado.php.
 * 1) Purga en LiteSpeed el sitemap y el hub de guías cuando se publica o actualiza una página.
 * 2) Avisa a Bing y demás buscadores IndexNow con la URL publicada.
 * No toca ajustes de WordPress. Las páginas legales (noindex) no se envían.
 * La clave IndexNow está también en https://inferium.es/<clave>.txt
 */
if (!defined('ABSPATH')) { exit; }

const INF_INDEXNOW_KEY = '632aaa5e8a46ad69a8cb546a875f2e9e';

function inf_idx_es_indexable($post) {
    if (!$post || $post->post_type !== 'page' || $post->post_status !== 'publish' || !empty($post->post_password)) { return false; }
    if ((int) get_option('blog_public') !== 1) { return false; }
    $layout = get_post_meta($post->ID, '_inferium_layout', true);
    $noindex = function_exists('inf_layouts_noindex') ? inf_layouts_noindex() : ['legal', 'privacidad', 'cookies', 'aviso'];
    return !in_array($layout, $noindex, true);
}

function inf_idx_purgar_sitemap() {
    foreach (['/wp-sitemap.xml', '/wp-sitemap-posts-page-1.xml', '/wp-sitemap-posts-page-2.xml', '/guias/', '/'] as $p) {
        do_action('litespeed_purge_url', home_url($p));
    }
}

function inf_indexnow_enviar(array $urls) {
    $urls = array_values(array_unique(array_filter($urls)));
    if (!$urls) { return null; }
    $host = wp_parse_url(home_url(), PHP_URL_HOST);
    $r = wp_remote_post('https://api.indexnow.org/indexnow', [
        'timeout' => 10,
        'headers' => ['Content-Type' => 'application/json; charset=utf-8'],
        'body' => wp_json_encode(['host' => $host, 'key' => INF_INDEXNOW_KEY, 'keyLocation' => home_url('/' . INF_INDEXNOW_KEY . '.txt'), 'urlList' => $urls]),
    ]);
    $code = is_wp_error($r) ? $r->get_error_message() : wp_remote_retrieve_response_code($r);
    update_option('inf_indexnow_ultimo', ['fecha' => current_time('mysql'), 'urls' => count($urls), 'respuesta' => $code], false);
    return $code;
}

// Al publicar (también las programadas que pasan de future a publish por el cron).
add_action('transition_post_status', function ($new, $old, $post) {
    if ($post->post_type !== 'page') { return; }
    if ($new === 'publish' || $old === 'publish') { inf_idx_purgar_sitemap(); }
    if ($new === 'publish' && inf_idx_es_indexable($post)) {
        $GLOBALS['inf_idx_cola'][] = get_permalink($post);
    }
}, 20, 3);

// Se envía una sola vez al final de la petición, con todas las URL acumuladas.
add_action('shutdown', function () {
    if (!empty($GLOBALS['inf_idx_cola'])) { inf_indexnow_enviar($GLOBALS['inf_idx_cola']); }
});

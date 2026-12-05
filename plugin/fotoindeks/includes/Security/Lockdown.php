<?php
declare(strict_types=1);

namespace Fotoindeks\Security;

use Fotoindeks\Media\Storage;

/**
 * Lukker WordPress' standardveje, der kunne afsløre billeder, brugernavne eller indhold:
 * - Fotoindeks-billeder skjules i /wp-json/wp/v2/media, i mediebiblioteket og på vedhæftningssider.
 * - /wp-json/wp/v2/users og forfattersider er kun for brugere, der må se brugerlisten.
 * - Feeds og ?author=N slås fra.
 */
final class Lockdown
{
    public function register(): void
    {
        // XML-RPC bruges ikke: ingen metoder, ingen pingbacks og intet login ad den vej (omgår ellers loginbegrænsningen).
        add_filter('xmlrpc_enabled', '__return_false');
        add_filter('xmlrpc_methods', static fn(): array => []);
        add_filter('wp_headers', static function (array $h): array {
            unset($h['X-Pingback']);
            return $h;
        });
        // Medie-REST: ingen Fotoindeks-vedhæftninger i lister, og enkeltopslag giver 404.
        add_filter('rest_attachment_query', [$this, 'excludeFromQuery']);
        add_filter('rest_prepare_attachment', [$this, 'hideSingle'], 10, 2);
        add_filter('ajax_query_attachments_args', [$this, 'excludeFromQuery']);
        // Vedhæftningssider og forfattersider.
        add_action('template_redirect', [$this, 'blockPages'], 1);
        // Brugerlisten i REST.
        add_filter('rest_endpoints', [$this, 'restrictUsers']);
        // Feeds.
        foreach (['do_feed', 'do_feed_rdf', 'do_feed_rss', 'do_feed_rss2', 'do_feed_atom', 'do_feed_rss2_comments', 'do_feed_atom_comments'] as $feed) {
            add_action($feed, [$this, 'noFeed'], 1);
        }
        remove_action('wp_head', 'feed_links', 2);
        remove_action('wp_head', 'feed_links_extra', 3);
        // Brugernavne må ikke kunne findes via ?author=N eller oEmbed.
        add_filter('oembed_response_data', static function (array $data): array {
            unset($data['author_name'], $data['author_url']);
            return $data;
        });
    }

    public function excludeFromQuery(array $args): array
    {
        $args['meta_query'] = array_merge((array) ($args['meta_query'] ?? []), [['key' => Storage::META_FLAG, 'compare' => 'NOT EXISTS']]);
        return $args;
    }

    /** @param \WP_REST_Response $response */
    public function hideSingle($response, $post)
    {
        if ($post instanceof \WP_Post && get_post_meta($post->ID, Storage::META_FLAG, true)) {
            return new \WP_Error('rest_post_invalid_id', 'Ugyldigt ID.', ['status' => 404]);
        }
        return $response;
    }

    public function blockPages(): void
    {
        $notFound = false;
        if (is_attachment()) {
            $id = (int) get_queried_object_id();
            $notFound = (bool) get_post_meta($id, Storage::META_FLAG, true) || !current_user_can('upload_files');
        }
        if (is_author() || isset($_GET['author'])) {
            $notFound = $notFound || !current_user_can('list_users');
        }
        if ($notFound) {
            global $wp_query;
            $wp_query->set_404();
            status_header(404);
            nocache_headers();
        }
    }

    public function restrictUsers(array $endpoints): array
    {
        if (current_user_can('list_users')) {
            return $endpoints;
        }
        foreach (array_keys($endpoints) as $route) {
            if (str_starts_with($route, '/wp/v2/users')) {
                unset($endpoints[$route]);
            }
        }
        return $endpoints;
    }

    public function noFeed(): void
    {
        status_header(404);
        nocache_headers();
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Ikke fundet';
        exit;
    }
}

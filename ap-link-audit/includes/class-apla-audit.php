<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class APLA_Audit {

    /**
     * Run a lightweight site-wide scan.
     * Returns array with:
     * - posts_scanned
     * - inbound_map (post_id => inbound_count)
     * - orphan_ids
     * - low_ids
     * - priority (array of rows)
     */
    public static function run( $args = [] ) {

        $defaults = [
            'post_types' => [ 'post', 'page' ],
            'exclude_categories' => [],
        ];
        $args = wp_parse_args( $args, $defaults );

        $post_types = array_values( array_filter( (array) $args['post_types'] ) );
        if ( empty( $post_types ) ) {
            $post_types = [ 'post', 'page' ];
        }

        $query_args = [
            'post_type'      => $post_types,
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'no_found_rows'  => true,
            'orderby'        => 'date',
            'order'          => 'DESC',
        ];

        if ( ! empty( $args['exclude_categories'] ) && in_array( 'post', $post_types, true ) ) {
            $query_args['category__not_in'] = array_map( 'intval', (array) $args['exclude_categories'] );
        }

        $post_ids = get_posts( $query_args );

        $inbound_map = [];
        foreach ( $post_ids as $pid ) {
            $inbound_map[ $pid ] = 0;
        }

        // Build inbound counts by scanning all internal links across content.
        foreach ( $post_ids as $source_id ) {
            $content = get_post_field( 'post_content', $source_id );
            if ( ! $content ) continue;

            $hrefs = self::extract_hrefs( $content );
            if ( empty( $hrefs ) ) continue;

            foreach ( $hrefs as $href ) {
                $target_id = url_to_postid( $href );
                if ( $target_id && isset( $inbound_map[ $target_id ] ) && $target_id !== $source_id ) {
                    $inbound_map[ $target_id ]++;
                }
            }
        }

        $orphan_ids = [];
        $low_ids    = [];

        foreach ( $inbound_map as $pid => $count ) {
            if ( $count === 0 ) {
                $orphan_ids[] = $pid;
            } elseif ( $count > 0 && $count <= 2 ) {
                $low_ids[] = $pid;
            }
        }

        // Priority list: orphans first, then low inbound.
        $priority_rows = [];

        foreach ( $orphan_ids as $pid ) {
            $priority_rows[] = self::row_for( $pid, $inbound_map[ $pid ], 'orphan' );
        }
        foreach ( $low_ids as $pid ) {
            $priority_rows[] = self::row_for( $pid, $inbound_map[ $pid ], 'low' );
        }

        // Sort by type severity then by date desc.
        usort( $priority_rows, function( $a, $b ) {
            $rank = [ 'orphan' => 0, 'low' => 1 ];
            $ra = $rank[ $a['issue'] ] ?? 9;
            $rb = $rank[ $b['issue'] ] ?? 9;
            if ( $ra !== $rb ) return $ra <=> $rb;
            return strtotime( $b['date'] ) <=> strtotime( $a['date'] );
        });

        return [
            'posts_scanned' => count( $post_ids ),
            'inbound_map'   => $inbound_map,
            'orphan_ids'    => $orphan_ids,
            'low_ids'       => $low_ids,
            'priority'      => $priority_rows,
        ];
    }

    public static function extract_hrefs( $content ) {
        $hrefs = [];
        if ( preg_match_all( '/href\s*=\s*["\']([^"\']+)["\']/i', $content, $matches ) ) {
            foreach ( $matches[1] as $url ) {
                $url = esc_url_raw( $url );
                if ( ! $url ) continue;

                // Only internal links.
                if ( strpos( $url, home_url() ) === 0 || strpos( $url, '/' ) === 0 ) {
                    // Normalize relative to absolute.
                    if ( strpos( $url, '/' ) === 0 && strpos( $url, '//' ) !== 0 ) {
                        $url = home_url( $url );
                    }
                    $hrefs[] = $url;
                }
            }
        }
        return array_values( array_unique( $hrefs ) );
    }

    private static function row_for( $pid, $inbound, $issue ) {
        $title = get_the_title( $pid );
        $url   = get_permalink( $pid );
        $date  = get_the_date( 'Y-m-d', $pid );
        $type  = get_post_type( $pid );

        return [
            'post_id' => $pid,
            'title'   => $title ? $title : '(no title)',
            'url'     => $url,
            'date'    => $date ?: '',
            'type'    => $type ?: '',
            'inbound' => (int) $inbound,
            'issue'   => $issue, // orphan|low
        ];
    }
}

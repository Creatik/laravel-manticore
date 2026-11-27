<?php

declare(strict_types=1);

namespace Creatik\Manticore\Functions;

/**
 * Manticore geo-spatial expression helpers.
 *
 * @see https://manual.manticoresearch.com/Functions/Geo_spatial_functions
 */
final class Geo
{
    /**
     * Geosphere distance between two points.
     *
     * Coordinates are radians and the result is meters unless options say otherwise
     * (`in` = deg|degrees|rad|radians, `out` = m|km|mi|..., `method` = adaptive|haversine).
     * Filter on an alias: GEODIST() cannot be used directly in WHERE.
     *
     * @param  array{in?: string, out?: string, method?: string}  $options
     */
    public static function distance(
        string|int|float $lat1,
        string|int|float $lon1,
        string|int|float $lat2,
        string|int|float $lon2,
        array $options = [],
    ): string {
        $args = implode(', ', [
            Expression::arg($lat1),
            Expression::arg($lon1),
            Expression::arg($lat2),
            Expression::arg($lon2),
        ]);

        if ($options !== []) {
            $args .= ', '.Expression::map($options);
        }

        return "GEODIST({$args})";
    }

    /**
     * Polygon on a plane. Points are `[x, y]` pairs for POLY2D().
     *
     * @param  array<int, array{0: string|int|float, 1: string|int|float}>  $points
     */
    public static function polygon(array $points): string
    {
        return 'POLY2D('.self::points($points).')';
    }

    /**
     * Polygon that follows the Earth's curvature. Points are `[lat, lon]` pairs for GEOPOLY2D().
     *
     * @param  array<int, array{0: string|int|float, 1: string|int|float}>  $points
     */
    public static function geoPolygon(array $points): string
    {
        return 'GEOPOLY2D('.self::points($points).')';
    }

    /**
     * @param  array<int, array{0: string|int|float, 1: string|int|float}>  $points
     */
    private static function points(array $points): string
    {
        $args = [];
        foreach ($points as $point) {
            $args[] = Expression::arg($point[0]);
            $args[] = Expression::arg($point[1]);
        }

        return implode(', ', $args);
    }
}

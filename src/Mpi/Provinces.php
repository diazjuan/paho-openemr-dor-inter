<?php

/**
 * Province names suggested in the Provincia field of the MPI search.
 *
 * The 31 provinces and the Distrito Nacional of the Dominican Republic, as
 * named by the Oficina Nacional de Estadística (ONE, "División territorial").
 * The MPI stores Patient.address.state as free text ("Distrito Nacional" in
 * the test records), so the field still accepts any name; this list only
 * helps typing. National data, the same for every hospital, so it is not a
 * setting (and does not fit the 255 characters of a globals row).
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Mpi;

final class Provinces
{
    public const NAMES = [
        'Azua', 'Bahoruco', 'Barahona', 'Dajabón', 'Distrito Nacional', 'Duarte', 'El Seibo', 'Elías Piña',
        'Espaillat', 'Hato Mayor', 'Hermanas Mirabal', 'Independencia', 'La Altagracia', 'La Romana', 'La Vega',
        'María Trinidad Sánchez', 'Monseñor Nouel', 'Monte Cristi', 'Monte Plata', 'Pedernales', 'Peravia',
        'Puerto Plata', 'Samaná', 'San Cristóbal', 'San José de Ocoa', 'San Juan', 'San Pedro de Macorís',
        'Sánchez Ramírez', 'Santiago', 'Santiago Rodríguez', 'Santo Domingo', 'Valverde',
    ];
}

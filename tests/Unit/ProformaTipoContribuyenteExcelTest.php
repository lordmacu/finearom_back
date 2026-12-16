<?php

namespace Tests\Unit;

use App\Services\ProformaService;
use PHPUnit\Framework\TestCase;

class ProformaTipoContribuyenteExcelTest extends TestCase
{
    public function test_traduce_los_textos_del_excel_al_tipo_de_la_ficha(): void
    {
        $casos = [
            'GRAN CONTRIBUYENTE' => 'gran_contribuyente',
            'Gran contribuyente autorretenedor' => 'gran_contribuyente',
            'RESPONSABLE DE IVA' => 'regimen_comun',
            'Régimen común' => 'regimen_comun',
            'NO RESPONSABLE' => 'no_responsable_iva',
            'No responsable de IVA' => 'no_responsable_iva',
            'RÉGIMEN SIMPLE DE TRIBUTACIÓN' => 'regimen_simple',
            'No residente en el país' => 'no_residente_pais',
        ];

        foreach ($casos as $texto => $esperado) {
            $this->assertSame($esperado, ProformaService::tipoContribuyenteDesdeTexto($texto), $texto);
        }
    }

    public function test_texto_vacio_o_desconocido_no_cambia_la_ficha(): void
    {
        $this->assertNull(ProformaService::tipoContribuyenteDesdeTexto(''));
        $this->assertNull(ProformaService::tipoContribuyenteDesdeTexto(null));
        $this->assertNull(ProformaService::tipoContribuyenteDesdeTexto('PERSONA NATURAL'));
    }

    public function test_detecta_bogota_con_o_sin_tilde(): void
    {
        $this->assertTrue(ProformaService::textoEsBogota('BOGOTA D.C.'));
        $this->assertTrue(ProformaService::textoEsBogota('Bogotá'));
        $this->assertFalse(ProformaService::textoEsBogota('Medellín'));
    }
}

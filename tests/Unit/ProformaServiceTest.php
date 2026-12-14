<?php

namespace Tests\Unit;

use App\Models\Client;
use App\Services\ProformaService;
use App\Services\TrmService;
use Carbon\Carbon;
use Mockery;
use PHPUnit\Framework\TestCase;

class ProformaServiceTest extends TestCase
{
    private function service(): ProformaService
    {
        return new ProformaService(Mockery::mock(TrmService::class));
    }

    /** Cliente con tipo de contribuyente y ciudad; los % guardados no se usan para retenciones. */
    private function client(string $tipo = 'gran_contribuyente', string $ciudad = 'Bogotá D.C.'): Client
    {
        $c = new Client();
        $c->iva = 19;
        $c->taxpayer_type = $tipo;
        $c->city = $ciudad;
        // valores viejos/mal cargados que la proforma debe ignorar
        $c->ica = 1.10;
        $c->reteiva = 1.104;
        $c->retefuente = 9;

        return $c;
    }

    private function lineas(float $usd, float $kg = 1): array
    {
        return [['code' => 'A', 'description' => 'X', 'quantity' => $kg, 'price_usd' => $usd]];
    }

    public function test_sin_retenciones_si_el_subtotal_no_supera_el_umbral(): void
    {
        // 100 USD * 4000 = 400.000 (< 524.000)
        $r = $this->service()->calcular($this->client(), $this->lineas(100), 'CO', 4000, 0);

        $this->assertFalse($r['retenciones_aplican']);
        $this->assertSame(0.0, $r['totals']['rete_fte']);
        $this->assertEqualsWithDelta(400000 * 1.19, $r['totals']['total'], 0.01);
    }

    // 150 USD * 4000 = 600.000 (> 524.000) -> IVA 114.000
    public function test_gran_contribuyente_en_bogota_aplica_tres_retenciones(): void
    {
        $r = $this->service()->calcular($this->client('gran_contribuyente', 'Bogotá D.C.'), $this->lineas(150), 'CO', 4000, 0);
        $t = $r['totals'];

        $this->assertTrue($r['retenciones_aplican']);
        $this->assertEqualsWithDelta(15000, $t['rete_fte'], 0.01);   // 2.5% del subtotal
        $this->assertEqualsWithDelta(6624, $t['rete_ica'], 0.01);    // 1.104% del subtotal
        $this->assertEqualsWithDelta(17100, $t['rete_iva'], 0.01);   // 15% del IVA
        $this->assertEqualsWithDelta(600000 + 114000 - 15000 - 6624 - 17100, $t['total'], 0.01);
    }

    public function test_gran_contribuyente_fuera_de_bogota_sin_reteica(): void
    {
        $t = $this->service()->calcular($this->client('gran_contribuyente', 'Medellín'), $this->lineas(150), 'CO', 4000, 0)['totals'];

        $this->assertEqualsWithDelta(15000, $t['rete_fte'], 0.01);
        $this->assertSame(0.0, $t['rete_ica']);
        $this->assertEqualsWithDelta(17100, $t['rete_iva'], 0.01);
    }

    public function test_responsable_de_iva_en_bogota_retefuente_y_reteica(): void
    {
        $t = $this->service()->calcular($this->client('regimen_comun', 'BOGOTA'), $this->lineas(150), 'CO', 4000, 0)['totals'];

        $this->assertEqualsWithDelta(15000, $t['rete_fte'], 0.01);
        $this->assertEqualsWithDelta(6624, $t['rete_ica'], 0.01);
        $this->assertSame(0.0, $t['rete_iva']);
        $this->assertEqualsWithDelta(600000 + 114000 - 15000 - 6624, $t['total'], 0.01);
    }

    public function test_responsable_de_iva_fuera_de_bogota_solo_retefuente(): void
    {
        $t = $this->service()->calcular($this->client('responsable_iva', 'Cali'), $this->lineas(150), 'CO', 4000, 0)['totals'];

        $this->assertEqualsWithDelta(15000, $t['rete_fte'], 0.01);
        $this->assertSame(0.0, $t['rete_ica']);
        $this->assertSame(0.0, $t['rete_iva']);
    }

    public function test_no_responsable_y_regimen_simple_sin_retenciones(): void
    {
        foreach (['no_responsable_iva', 'regimen_simple'] as $tipo) {
            $t = $this->service()->calcular($this->client($tipo, 'Bogotá'), $this->lineas(150), 'CO', 4000, 0)['totals'];

            $this->assertSame(0.0, $t['rete_fte'], $tipo);
            $this->assertSame(0.0, $t['rete_ica'], $tipo);
            $this->assertSame(0.0, $t['rete_iva'], $tipo);
        }
    }

    public function test_flete_solo_si_el_subtotal_es_menor_a_dos_millones(): void
    {
        $pequena = $this->service()->calcular($this->client(), $this->lineas(100), 'CO', 4000, 50000);
        $this->assertTrue($pequena['flete_aplica']);
        $this->assertSame(50000.0, $pequena['totals']['flete']);

        // 600 USD * 4000 = 2.400.000 (>= 2.000.000): el flete se ignora
        $grande = $this->service()->calcular($this->client(), $this->lineas(600), 'CO', 4000, 50000);
        $this->assertFalse($grande['flete_aplica']);
        $this->assertSame(0.0, $grande['totals']['flete']);
    }

    public function test_exportacion_va_en_usd_sin_impuestos_ni_flete(): void
    {
        $r = $this->service()->calcular($this->client(), $this->lineas(150), 'US', 0, 50000);

        $this->assertSame(150.0, $r['totals']['subtotal']);
        $this->assertSame(0.0, $r['totals']['iva']);
        $this->assertSame(0.0, $r['totals']['flete']);
        $this->assertSame(150.0, $r['totals']['total']);
    }

    public function test_trm_elegida_o_la_del_dia(): void
    {
        $trm = Mockery::mock(TrmService::class);
        $trm->shouldReceive('getTrm')->with('2026-12-14')->andReturn(3800.0);
        $s = new ProformaService($trm);

        $this->assertSame(4100.5, $s->resolverTrm('CO', '2026-12-14', '4100.50'));
        $this->assertSame(3800.0, $s->resolverTrm('CO', '2026-12-14', null));
        $this->assertSame(3800.0, $s->resolverTrm('CO', '2026-12-14', 0));
        $this->assertSame(0.0, $s->resolverTrm('US', '2026-12-14', 4100));
    }

    public function test_vigencia_en_dias_habiles(): void
    {
        $s = $this->service();
        $emision = Carbon::parse('2026-10-19'); // lunes

        $this->assertSame('2026-10-29', $s->venceEl($emision)->toDateString()); // 8 hábiles después

        $this->assertSame('vigente', $s->vigencia($emision, Carbon::parse('2026-10-20'))['estado']);
        $this->assertSame('por_vencer', $s->vigencia($emision, Carbon::parse('2026-10-27'))['estado']);
        $this->assertSame('vencida', $s->vigencia($emision, Carbon::parse('2026-10-30'))['estado']);
    }
}

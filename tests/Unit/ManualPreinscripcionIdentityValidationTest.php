<?php

namespace Tests\Unit;

use App\Http\Controllers\PostulanteController;
use App\Models\Postulante;
use Illuminate\Http\Request;
use ReflectionMethod;
use Tests\TestCase;

class ManualPreinscripcionIdentityValidationTest extends TestCase
{
    public function test_manual_entry_matches_names_birth_date_phone_and_email(): void
    {
        $postulante = $this->postulanteRegistrado();
        $request = new Request([
            'primer_apellido' => 'quispe',
            'segundo_apellido' => '  huanca ',
            'nombres' => 'juan   carlos',
            'correo' => 'POSTULANTE@EXAMPLE.COM ',
            'celular' => '987-654-321',
            'fec_nacimiento' => '2000-01-15',
        ]);

        $this->assertTrue($this->coincide($postulante, $request));
    }

    public function test_manual_entry_ignores_empty_existing_identity_fields(): void
    {
        $postulante = new Postulante([
            'primer_apellido' => ' ',
            'segundo_apellido' => null,
            'nombres' => '',
            'email' => '   ',
            'celular' => null,
            'fec_nacimiento' => '',
        ]);
        $request = new Request([
            'primer_apellido' => 'QUISPE',
            'segundo_apellido' => 'HUANCA',
            'nombres' => 'JUAN CARLOS',
            'correo' => 'postulante@example.com',
            'celular' => '987654321',
            'fec_nacimiento' => '2000-01-15',
        ]);

        $this->assertTrue($this->coincide($postulante, $request));
    }

    public function test_manual_entry_rejects_mismatches_in_identity_fields(): void
    {
        $mismatches = [
            ['primer_apellido' => 'MAMANI'],
            ['segundo_apellido' => 'CONDORI'],
            ['nombres' => 'NOMBRE INCORRECTO'],
            ['correo' => 'otro@example.com'],
            ['celular' => '912345678'],
            ['fec_nacimiento' => '2001-02-16'],
        ];

        foreach ($mismatches as $mismatch) {
            $request = new Request(array_merge([
                'primer_apellido' => 'QUISPE',
                'segundo_apellido' => 'HUANCA',
                'nombres' => 'JUAN CARLOS',
                'correo' => 'postulante@example.com',
                'celular' => '987654321',
                'fec_nacimiento' => '2000-01-15',
            ], $mismatch));

            $this->assertFalse($this->coincide($this->postulanteRegistrado(), $request));
        }
    }

    private function coincide(Postulante $postulante, Request $request): bool
    {
        $method = new ReflectionMethod(PostulanteController::class, 'coincideIdentidadPreexistente');
        $method->setAccessible(true);

        return $method->invoke(new PostulanteController(), $postulante, $request);
    }

    private function postulanteRegistrado(): Postulante
    {
        return new Postulante([
            'primer_apellido' => 'QUISPE',
            'segundo_apellido' => 'HUANCA',
            'nombres' => 'JUAN CARLOS',
            'email' => 'postulante@example.com',
            'celular' => '987654321',
            'fec_nacimiento' => '2000-01-15',
        ]);
    }
}

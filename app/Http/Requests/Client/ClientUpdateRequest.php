<?php

namespace App\Http\Requests\Client;

use App\Models\Client;
use App\Support\ClientCreditTermPermission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ClientUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $clientId = $this->route('clientId');

        // Si es el flujo público, el ID viene encriptado en el token
        $isExternalFlow = false;
        if (!$clientId && $this->route('token')) {
            $isExternalFlow = true;
            try {
                $clientId = decrypt($this->route('token'));
            } catch (\Exception $e) {
                // Token inválido, dejar clientId como null
            }
        }

        // Flujo admin: solo client_name es obligatorio (nit no se edita).
        // Flujo externo (cliente llena el link público): client_name y email
        // obligatorios.
        $clientNameRule = 'required';
        $emailRule = $isExternalFlow ? 'required' : 'nullable';

        return [
            'client_name' => [$clientNameRule, 'string', 'max:255'],
            'nit' => ['nullable', 'string', 'max:255', 'unique:clients,nit,' . $clientId],
            'payment_type' => ['nullable', 'in:cash,credit'],
            'email' => [$emailRule, 'string', 'max:255', 'unique:clients,email,' . $clientId],
            'executive_email' => ['nullable', 'string', 'max:500'],
            'executive_phone' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:255'],
            'registration_address' => ['nullable', 'string', 'max:255'],
            'registration_city' => ['nullable', 'string', 'max:255'],
            'billing_closure' => ['nullable', 'string', 'max:255'],
            'billing_closure_date' => ['nullable', 'date'],
            'commercial_conditions' => ['nullable', 'string'],
            'commercial_terms' => ['nullable', 'string'],
            'proforma_invoice' => ['nullable', 'boolean'],
            'payment_method' => ['nullable', 'in:1,2'],
            'payment_day' => ['nullable', 'integer'],
            'status' => ['nullable', 'in:active,inactive'],
            'dispatch_confirmation_email' => ['nullable', 'string', 'max:500'],
            'accounting_contact_email' => ['nullable', 'string', 'max:500'],
            'portfolio_contact_email' => ['nullable', 'string', 'max:500'],
            'compras_email' => ['nullable', 'string', 'max:500'],
            'logistics_email' => ['nullable', 'string', 'max:500'],
            'trm' => ['nullable', 'string', 'max:255'],
            'temporal_mark' => ['nullable', 'string', 'max:255'],
            'business_name' => ['nullable', 'string', 'max:255'],
            'country' => ['nullable', 'string', 'max:255'],
            'is_in_free_zone' => ['nullable', 'boolean'],
            'operation_type' => ['nullable', 'in:nacional,extranjero'],
            'purchasing_contact_name' => ['nullable', 'string', 'max:255'],
            'purchasing_contact_phone' => ['nullable', 'string', 'max:255'],
            'purchasing_contact_email' => ['nullable', 'string', 'max:500'],
            'logistics_contact_name' => ['nullable', 'string', 'max:255'],
            'logistics_contact_phone' => ['nullable', 'string', 'max:255'],
            'dispatch_conditions' => ['nullable', 'string'],
            'billing_contact_name' => ['nullable', 'string', 'max:255'],
            'billing_contact_phone' => ['nullable', 'string', 'max:255'],
            'taxpayer_type' => ['nullable', 'string', 'max:255'],
            'credit_term' => ['nullable', 'integer'],
            'client_type' => ['nullable', 'string', 'max:10'],
            'lead_time' => ['nullable', 'integer'],
            'requires_study' => ['nullable', 'boolean'],
            'first_dispatch_date' => ['nullable', 'date'],
            'estimated_launch_date' => ['nullable', 'date'],
            'first_dispatch_quantity' => ['nullable', 'numeric'],
            'purchase_frequency' => ['nullable', 'string', 'max:255'],
            'estimated_monthly_quantity' => ['nullable', 'numeric'],
            'product_category' => ['nullable', 'string', 'max:500'],
            'portfolio_contact_name' => ['nullable', 'string', 'max:255'],
            'portfolio_contact_phone' => ['nullable', 'string', 'max:255'],
            'r_and_d_contact_name' => ['nullable', 'string', 'max:255'],
            'r_and_d_contact_phone' => ['nullable', 'string', 'max:255'],
            'r_and_d_contact_email' => ['nullable', 'string', 'max:500'],
            'data_consent' => ['nullable', 'boolean'],
            'marketing_consent' => ['nullable', 'boolean'],
            'ica' => ['nullable', 'numeric'],
            'retefuente' => ['nullable', 'numeric'],
            'reteiva' => ['nullable', 'numeric'],
            'iva' => ['nullable', 'numeric'],
            'rut_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'max:5120'],
            'camara_comercio_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'max:5120'],
            'cedula_representante_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'max:5120'],
            'declaracion_renta_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'max:5120'],
            'estados_financieros_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'max:5120'],
        ];
    }

    /**
     * El plazo de crédito de un cliente existente solo lo cambian quienes tienen
     * el permiso (ver ClientCreditTermPermission). Enviar el mismo valor que ya
     * tiene no cuenta como cambio. El flujo público por token ya lo ignora.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $clientId = $this->route('clientId');
            if (! $clientId || ! $this->has('credit_term')) {
                return;
            }

            $client = Client::query()->find($clientId);
            if (! $client || ClientCreditTermPermission::allows($this->user())) {
                return;
            }

            if ($this->normalizarPlazo($this->input('credit_term')) !== $this->normalizarPlazo($client->credit_term)) {
                $validator->errors()->add('credit_term', 'No tienes permiso para modificar el plazo de crédito.');
            }
        });
    }

    private function normalizarPlazo(mixed $valor): ?int
    {
        return ($valor === null || $valor === '' || $valor === 'null') ? null : (int) $valor;
    }

    public function messages(): array
    {
        return [
            'nit.unique' => 'Ya existe un cliente con este NIT. Para crear uno nuevo debes eliminar el existente.',
            'email.unique' => 'Ya existe un cliente con este email. Para crear uno nuevo debes eliminar el existente.',
        ];
    }
}

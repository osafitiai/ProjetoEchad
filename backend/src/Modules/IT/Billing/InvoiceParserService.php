<?php

declare(strict_types=1);

namespace Echad\Modules\IT\Billing;

use SimpleXMLElement;
use Throwable;

final class InvoiceParserService
{
    /**
     * @return array{
     *   doc_kind: string,
     *   vendor_cnpj: ?string,
     *   taker_cnpj: ?string,
     *   vendor_name: ?string,
     *   invoice_number: ?string,
     *   competence_month: ?string,
     *   amount: ?float,
     *   due_date: ?string,
     *   barcode_or_key: ?string,
     *   raw_payload: array<string, mixed>
     * }
     */
    public function parseFile(string $filePath, string $extension): array
    {
        $ext = strtolower($extension);
        if ($ext === 'xml') {
            return $this->parseXml($filePath);
        }

        return $this->parsePdf($filePath);
    }

    private function parseXml(string $filePath): array
    {
        $content = file_get_contents($filePath) ?: '';
        if ($content === '') {
            return $this->emptyResult('nfe_xml');
        }

        $prevUseErrors = libxml_use_internal_errors(true);
        try {
            // LIBXML_NONET previne acesso externo (XXE)
            $xml = new SimpleXMLElement($content, LIBXML_NONET | LIBXML_NOCDATA);
            $json = json_decode((string) json_encode($xml), true);
            $flat = is_array($json) ? $json : [];

            $isNfse = str_contains(strtolower($content), 'nfse') || str_contains(strtolower($content), 'compnfse');
            $docKind = $isNfse ? 'nfse_xml' : 'nfe_xml';

            $vendorCnpj = $this->findFirstByKeys($flat, ['PrestadorServico', 'Emitente', 'emit', 'CNPJ', 'Cnpj']);
            $takerCnpj = $this->findFirstByKeys($flat, ['TomadorServico', 'Destinatario', 'dest']);
            if (is_array($takerCnpj)) {
                $takerCnpj = $this->findFirstByKeys($takerCnpj, ['CNPJ', 'Cnpj', 'CpfCnpj']);
            }
            if (is_array($vendorCnpj)) {
                $vendorCnpj = $this->findFirstByKeys($vendorCnpj, ['CNPJ', 'Cnpj', 'CpfCnpj']);
            }

            $vendorName = $this->findFirstScalar($flat, ['RazaoSocial', 'xNome', 'NomeFantasia']);
            $invoiceNumber = $this->findFirstScalar($flat, ['Numero', 'nNF', 'NumeroNfse']);
            $amountStr = $this->findFirstScalar($flat, ['ValorLiquidoNfse', 'ValorServicos', 'vNF', 'vLiq']);
            $issueDate = $this->findFirstScalar($flat, ['DataEmissao', 'dhEmi', 'dEmi']);
            $dueDate = $this->findFirstScalar($flat, ['dVenc', 'DataVencimento']);
            $key = $this->findFirstScalar($flat, ['chNFe', 'CodigoVerificacao']);

            $competence = $issueDate ? substr((string) $issueDate, 0, 7) : date('Y-m');

            return [
                'doc_kind' => $docKind,
                'vendor_cnpj' => $this->onlyDigits($vendorCnpj),
                'taker_cnpj' => $this->onlyDigits($takerCnpj),
                'vendor_name' => $vendorName ? (string) $vendorName : null,
                'invoice_number' => $invoiceNumber ? (string) $invoiceNumber : null,
                'competence_month' => preg_match('/^\d{4}-\d{2}$/', $competence) ? $competence : date('Y-m'),
                'amount' => $amountStr !== null ? (float) str_replace(',', '.', (string) $amountStr) : null,
                'due_date' => $dueDate ? substr((string) $dueDate, 0, 10) : ($issueDate ? substr((string) $issueDate, 0, 10) : null),
                'barcode_or_key' => $key ? (string) $key : null,
                'raw_payload' => $flat,
            ];
        } catch (Throwable) {
            return $this->emptyResult('nfe_xml');
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prevUseErrors);
        }
    }

    private function parsePdf(string $filePath): array
    {
        $text = '';
        if (class_exists(\Smalot\PdfParser\Parser::class)) {
            try {
                $parser = new \Smalot\PdfParser\Parser();
                $pdf = $parser->parseFile($filePath);
                $text = $pdf->getText();
            } catch (Throwable) {
                $text = '';
            }
        } else {
            // Fallback leve: extrai strings legíveis caso seja PDF textual simples
            $raw = file_get_contents($filePath) ?: '';
            $text = preg_replace('/[^\x20-\x7E\xA0-\xFF\r\n]/', ' ', $raw) ?? '';
        }

        $barcode = null;
        if (preg_match('/(\d{5}[\.\s]?\d{5}\s?\d{5}[\.\s]?\d{6}\s?\d{5}[\.\s]?\d{6}\s?\d\s?\d{14}|\d{44,48})/', $text, $m)) {
            $barcode = preg_replace('/\D/', '', $m[1]);
        }

        $cnpj = null;
        if (preg_match('/(\d{2}\.\d{3}\.\d{3}\/\d{4}-\d{2})/', $text, $m)) {
            $cnpj = preg_replace('/\D/', '', $m[1]);
        }

        $amount = null;
        if (preg_match('/R\$\s*([\d\.]+,\d{2})/i', $text, $m)) {
            $normalized = str_replace(['.', ','], ['', '.'], $m[1]);
            $amount = (float) $normalized;
        }

        $dueDate = null;
        if (preg_match('/(\d{2})\/(\d{2})\/(\d{4})/', $text, $m)) {
            $dueDate = "{$m[3]}-{$m[2]}-{$m[1]}";
        }

        return [
            'doc_kind' => $barcode ? 'boleto' : 'fatura',
            'vendor_cnpj' => $cnpj,
            'taker_cnpj' => null,
            'vendor_name' => null,
            'invoice_number' => null,
            'competence_month' => $dueDate ? substr($dueDate, 0, 7) : date('Y-m'),
            'amount' => $amount,
            'due_date' => $dueDate,
            'barcode_or_key' => $barcode,
            'raw_payload' => ['extracted_text_length' => strlen($text)],
        ];
    }

    private function emptyResult(string $docKind): array
    {
        return [
            'doc_kind' => $docKind,
            'vendor_cnpj' => null,
            'taker_cnpj' => null,
            'vendor_name' => null,
            'invoice_number' => null,
            'competence_month' => date('Y-m'),
            'amount' => null,
            'due_date' => null,
            'barcode_or_key' => null,
            'raw_payload' => [],
        ];
    }

    private function findFirstByKeys(array $data, array $keys): mixed
    {
        foreach ($keys as $k) {
            if (isset($data[$k])) {
                return $data[$k];
            }
        }
        foreach ($data as $v) {
            if (is_array($v)) {
                $found = $this->findFirstByKeys($v, $keys);
                if ($found !== null) {
                    return $found;
                }
            }
        }
        return null;
    }

    private function findFirstScalar(array $data, array $keys): ?string
    {
        foreach ($keys as $k) {
            if (isset($data[$k]) && !is_array($data[$k])) {
                $val = trim((string) $data[$k]);
                if ($val !== '') {
                    return $val;
                }
            }
        }
        foreach ($data as $v) {
            if (is_array($v)) {
                $found = $this->findFirstScalar($v, $keys);
                if ($found !== null) {
                    return $found;
                }
            }
        }
        return null;
    }

    private function onlyDigits(mixed $val): ?string
    {
        if (!is_string($val) && !is_numeric($val)) {
            return null;
        }
        $digits = preg_replace('/\D/', '', (string) $val) ?? '';
        return strlen($digits) === 14 ? $digits : null;
    }
}

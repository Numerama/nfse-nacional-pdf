<?php

namespace NfsePdf;

use TCPDF;

class NfsePdfGenerator
{
    private $pdf;
    private $data;
    private $margin = 5;
    private $logoSvg = null;
    private $headerInfo = [
        'municipalityLine' => null,
        'secretariatLine'  => null,
        'phoneLine'        => null,
        'emailLine'        => null,
    ];

    public function __construct()
    {
        $this->pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        $this->pdf->SetCreator('Software Numerama');
        $this->pdf->SetAuthor('Numerama');
        $this->pdf->SetTitle('DANFSe');
        $this->pdf->SetSubject('Documento Auxiliar da NFS-e');
        $this->pdf->SetMargins($this->margin, $this->margin, $this->margin);
        $this->pdf->SetAutoPageBreak(true, $this->margin);
        $this->pdf->SetFont('helvetica', '', 8);
    }

    /**
     * Set SVG content for the logo rendered in the top-left
     * corner of the header. Pass the raw SVG XML string.
     *
     * Example:
     *  $svg = file_get_contents('BrasaoCriciuma.svg');
     *  $generator->setLogoSvg($svg);
     */
    public function setLogoSvg(string $svgContent)
    {
        $this->logoSvg = $svgContent;

        return $this;
    }

    public function setCancelada(bool $cancelada) {
        $this->cancelada = $cancelada;

        return $this;
    }

    public function setDestacaRetencaoIrrf(bool $destacaRetencaoIrrf) {
        $this->destacaRetencaoIrrf = $destacaRetencaoIrrf;

        return $this;
    }

    public function setCidadeTomador(string $cidadeTomador) {
        $this->cidadeTomador = $cidadeTomador;

        return $this;
    }
    public function setUfTomador(string $ufTomador) {
        $this->ufTomador = $ufTomador;

        return $this;
    }


    public function setHeaderInfo(array $headerInfo)
    {
        $this->headerInfo = array_merge($this->headerInfo, $headerInfo);

        return $this;
    }

    public function parseXml($xmlFile)
    {
        $xml = simplexml_load_file($xmlFile);
        if ($xml === false) {
            throw new \Exception('Failed to parse XML file');
        }

        $ns = $xml->getNamespaces(true);
        $infNFSe = $xml->children($ns[''])->infNFSe;
        $dps = $infNFSe->children($ns[''])->DPS->children($ns[''])->infDPS;

        // Extract Id attribute using attributes() method
        $id = (string)$infNFSe->attributes()->Id;
        // Chave de acesso is the Id value without "NFS" prefix for display
        $chaveAcesso = preg_replace('/^NFS/', '', $id);
        $opSimpNac = '';
        $regApTribSN = '';
        if (isset($dps->prest) && isset($dps->prest->regTrib) && isset($dps->prest->regTrib->opSimpNac)) {
            $opSimpNac = (string)$dps->prest->regTrib->opSimpNac;
        }
        if (isset($dps->prest) && isset($dps->prest->regTrib) && isset($dps->prest->regTrib->regApTribSN)) {
            $regApTribSN = (string)$dps->prest->regTrib->regApTribSN;
        }

        $tomaEndNac = $dps->toma->end->endNac ?? null;

        $this->data = [
            'chaveAcesso' => $chaveAcesso,
            'numeroNfse' => (string)$infNFSe->nNFSe,
            'localEmissao' => (string)$infNFSe->xLocEmi,
            'localPrestacao' => (string)$infNFSe->xLocPrestacao,
            'localIncidencia' => (string)$infNFSe->xLocIncid,
            'tribNac' => (string)$infNFSe->xTribNac,
            'dataProcessamento' => $this->formatDateTime((string)$infNFSe->dhProc),
            'numeroDFSe' => (string)$infNFSe->nDFSe,
            'tpEmit' => (string) $dps->tpEmit,
            'cStat' => (string) $infNFSe->cStat,
            'ambGer' => (string) $infNFSe->ambGer,
            'tpAmb' => (string) $dps->tpAmb,
            'emitente' => [
                'cnpj' => $this->formatCnpjCpf((string)$infNFSe->emit->CNPJ),
                'nome' => (string)$infNFSe->emit->xNome,
                'IM' => (string)($infNFSe->emit->IM ?? '-'),
                'logradouro' => (string)$infNFSe->emit->enderNac->xLgr,
                'numero' => (string)$infNFSe->emit->enderNac->nro,
                'bairro' => (string)$infNFSe->emit->enderNac->xBairro,
                'municipio' => (string)$infNFSe->emit->enderNac->cMun,
                'uf' => (string)$infNFSe->emit->enderNac->UF,
                'cep' => $this->formatCep((string)$infNFSe->emit->enderNac->CEP),
                'fone' => isset($infNFSe->emit->fone) ? $this->formatPhone((string)$infNFSe->emit->fone) : '-',
                'email' => (string)$infNFSe->emit->email ?? '-',
                'cLocEmi' => $this->formatIBGE((string)($dps->cLocEmi ?? '-'))
            ],
            'tomador' => [
                'cnpj' => $this->formatCnpjCpf((string)((($dps->toma->CNPJ ?? $dps->toma->CPF) ?? $dps->toma->NIF) ?? '-')),
                'nome' => (string)$dps->toma->xNome,
                'IM' => (string)($dps->toma->IM ?? '-'),
                'email' => (string)$dps->toma->email ?? '-',
                'logradouro' => (string)($dps->toma->end->xLgr ?? '-'),
                'numero' => (string)($dps->toma->end->nro ?? ''),
                'complemento' => (string)($dps->toma->end->xCpl ?? '-'),
                'bairro' => (string)($dps->toma->end->xBairro ?? '-'),
                'municipio' => (string)($this->cidadeTomador ?? '-'), // $dps->toma->end->endExt->cMun
                'uf' => (string)($this->ufTomador ?? '-'), //$infNFSe->emit->enderNac->UF,
                'cep'  => $this->formatCep((string)($tomaEndNac->CEP ?? '-')), // $dps->toma->end->endExt->CEP
                'fone' => isset($dps->toma->fone) ? $this->formatPhone((string)$dps->toma->fone) : '-',
                'cMun' => $this->formatIBGE((string)($tomaEndNac->cMun ?? '-')),
            ],
            'servico' => [
                'codTribNac' => $this->formatCodTribNac((string)$dps->serv->cServ->cTribNac),
                'cTribMun' => $this->formatCodTribMun((string)$dps->serv->cServ->cTribMun ?? '-'),
                'descricao' => (string)$dps->serv->cServ->xDescServ,
                'cNBS' => $this->formatNBS((string)$dps->serv->cServ->cNBS ?? '-'),
                'infoComplementar' => (string)$dps->serv->infoCompl->xInfComp ?? '-',
            ],
            'valores' => [
                'valorServico' => (float)$dps->valores->vServPrest->vServ,
                'valorLiquido' => (float)$infNFSe->valores->vLiq,
                'valorTotalRet' => (float)$infNFSe->valores->vTotalRet,
                'bcIssqn' => (float)($infNFSe->valores->vBC ?? '0,00'),
                'aliqAplicada' => (float)($infNFSe->valores->pAliqAplic ?? '0,00'),
                'issqnApurado' => (float)($infNFSe->valores->vISSQN ?? '0,00'),
                'descIncondicionado' => (float)($dps->valores->vDescCondIncond->vDescIncond ?? '0,00'),
            ],
            'dps' => [
                'numero' => (string)$dps->nDPS,
                'serie' => (string)$dps->serie,
                'competencia' => $this->formatDate((string)$dps->dCompet),
                'dataEmissao' => $this->formatDateTime((string)$dps->dhEmi),
            ],
            'tributacao' => [
                'tribISSQN' => (string)$dps->valores->trib->tribMun->tribISSQN,
                'tpRetISSQN' => (string)$dps->valores->trib->tribMun->tpRetISSQN,
                'pTotTribFed' => isset($dps->valores->trib->totTrib->pTotTrib) ? number_format((float)$dps->valores->trib->totTrib->pTotTrib->pTotTribFed, 2, ',', '.') : '0,00',
                'pTotTribEst' => isset($dps->valores->trib->totTrib->pTotTrib) ? number_format((float)$dps->valores->trib->totTrib->pTotTrib->pTotTribEst, 2, ',', '.') : '0,00',
                'pTotTribMun' => isset($dps->valores->trib->totTrib->pTotTrib) ? number_format((float)$dps->valores->trib->totTrib->pTotTrib->pTotTribMun, 2, ',', '.') : '0,00',
                'opSimpNac' => $opSimpNac,
                'regApTribSN' => $regApTribSN,
                'vRetIRRF' => isset($dps->valores->trib->tribFed->vRetIRRF) ? 'R$ ' . number_format((float)$dps->valores->trib->tribFed->vRetIRRF, 2, ',', '.') : '-',
                'vRetCSLL' => isset($dps->valores->trib->tribFed->vRetCSLL) ? 'R$ ' . number_format((float)$dps->valores->trib->tribFed->vRetCSLL, 2, ',', '.') : '-',
                'vPis' => isset($dps->valores->trib->tribFed->piscofins->vPis) ? 'R$ ' . number_format((float) $dps->valores->trib->tribFed->piscofins->vPis, 2, ',', '.') : '-',
                'vCofins' => isset($dps->valores->trib->tribFed->piscofins->vCofins) ? 'R$ ' . number_format((float) $dps->valores->trib->tribFed->piscofins->vCofins, 2, ',', '.') : '-',
                'tipoRetencaoISSQN' => $this->tipoRetencaoISSQN((string) $dps->valores->trib->tribMun->tpRetISSQN),
                'tipoRetencaoPisCofins' => $this->retencaoPisCofins(isset($dps->valores->trib->tribFed->piscofins->tpRetPisCofins) ? (string) $dps->valores->trib->tribFed->piscofins->tpRetPisCofins : ''),
                'vRetCp' => isset($dps->valores->trib->tribFed->vRetCP) ? 'R$ ' . number_format((float)$dps->valores->trib->tribFed->vRetCP, 2, ',', '.') : '-'
            ],
            'IbsCbs' => [
                'exclusoesBaseCalculo' => isset($dps->IBSCBS)
                    ? 'R$ ' . number_format(
                        (float) ($dps->valores->vDescCondIncond->vDescIncond ?? 0)
                        + (float) ($infNFSe->IBSCBS->valores->vCalcReeRepRes ?? 0)
                        + (float) ($infNFSe->valores->vISSQN ?? 0)
                        + (float) ($dps->valores->trib->tribFed->piscofins->vPis ?? 0)
                        + (float) ($dps->valores->trib->tribFed->piscofins->vCofins ?? 0),
                        2, ',', '.'
                    )
                    : '-',
                'cIndOp' => isset($dps->IBSCBS) ? (string)$dps->IBSCBS->cIndOp : '-',
                'CST' => isset($dps->IBSCBS->valores->trib) ? (string)$dps->IBSCBS->valores->trib->gIBSCBS->CST : '-',
                'cClassTrib' => isset($dps->IBSCBS) ? (string)$dps->IBSCBS->valores->trib->gIBSCBS->cClassTrib : '-',
                'cLocalidadeIncid' => isset($dps->IBSCBS) && isset($infNFSe->IBSCBS) ? (string)$infNFSe->IBSCBS->cLocalidadeIncid : '-',
                'xLocalidadeIncid' => isset($dps->IBSCBS) && isset($infNFSe->IBSCBS) ? (string)$infNFSe->IBSCBS->xLocalidadeIncid : '-',
                'vBC' => isset($dps->IBSCBS) && isset($infNFSe->IBSCBS) ? 'R$ ' . number_format((float)$infNFSe->IBSCBS->valores->vBC, 2, ',', '.') : '-',
                'pIBSUF' => isset($dps->IBSCBS) && isset($infNFSe->IBSCBS) ? number_format((float)$infNFSe->IBSCBS->valores->uf->pIBSUF, 2, ',', '.') . ' %' : '-',
                'pIBSMun' => isset($dps->IBSCBS) && isset($infNFSe->IBSCBS) ? number_format((float)$infNFSe->IBSCBS->valores->mun->pIBSMun, 2, ',', '.') . ' %' : '-',
                'pAliqEfetMun' => isset($dps->IBSCBS) && isset($infNFSe->IBSCBS) ? number_format((float)$infNFSe->IBSCBS->valores->mun->pAliqEfetMun, 2, ',', '.') . ' %' : '-',
                'vIBSMun' => isset($dps->IBSCBS) && isset($infNFSe->IBSCBS) ? 'R$ ' . number_format((float)$infNFSe->IBSCBS->totCIBS->gIBS->gIBSMunTot->vIBSMun, 2, ',', '.') : '-',
                'pAliqEfetUF' => isset($dps->IBSCBS) && isset($infNFSe->IBSCBS) ? number_format((float)$infNFSe->IBSCBS->valores->uf->pAliqEfetUF, 2, ',', '.') . ' %' : '-',
                'vIBSTot' => isset($dps->IBSCBS) && isset($infNFSe->IBSCBS) ? 'R$ ' . number_format((float)$infNFSe->IBSCBS->totCIBS->gIBS->vIBSTot, 2, ',', '.') : '-',
                'pCBS' => isset($dps->IBSCBS) && isset($infNFSe->IBSCBS) ? number_format((float)$infNFSe->IBSCBS->valores->fed->pCBS, 2, ',', '.') . ' %' : '-',
                'pAliqEfetCBS' => isset($dps->IBSCBS) && isset($infNFSe->IBSCBS) ? number_format((float)$infNFSe->IBSCBS->valores->fed->pAliqEfetCBS, 2, ',', '.') . ' %' : '-',
                'vCBS' => isset($dps->IBSCBS) && isset($infNFSe->IBSCBS) ? 'R$ ' . number_format((float)$infNFSe->IBSCBS->totCIBS->gCBS->vCBS, 2, ',', '.') : '-',
                'vTotIBSCBS' => isset($dps->IBSCBS) && isset($infNFSe->IBSCBS) ? 'R$ ' . number_format((float)$infNFSe->IBSCBS->totCIBS->gIBS->vIBSTot + (float)$infNFSe->IBSCBS->totCIBS->gCBS->vCBS, 2, ',', '.') : '-',
            ]
        ];

        return $this;
    }

    public function generate()
    {
        $this->pdf->AddPage();

        $this->addHeader();
        $this->addHorizontalLine();
        $this->addDadosNfse();
        $this->addHorizontalLine();
        $this->addEmitente();
        $this->addHorizontalLine();
        $this->addTomador();
        $this->addHorizontalLine(false);
        $this->addServico();
        $this->addHorizontalLine();
        $this->addTributacao();
        $this->addHorizontalLine();
        $this->addValores();
        $this->addHorizontalLine();
        $this->addTotaisTributos();
        $this->addCanhoto();

        // Draw border around the entire document after all content is added
        // This ensures it encompasses everything including "INFORMAÇÕES COMPLEMENTARES"
        $this->drawDocumentBorder();

        if ($this->cancelada) {
            $this->drawWatermark('CANCELADA');
        }

        return $this->pdf;
    }

    private function drawWatermark(string $texto) {
        $this->pdf->SetFont('helvetica', '', 80);
        $this->pdf->SetTextColor(190, 190, 190);
        $this->pdf->StartTransform();
        $this->pdf->Rotate(45, 105, 148.5);
        $this->pdf->SetXY(5, 120);
        $this->pdf->Cell(200, 20, $texto, 0, 0, 'C');
        $this->pdf->StopTransform();
        $this->pdf->SetTextColor(0, 0, 0);
    }

    private function drawDocumentBorder()
    {
        // Draw a rectangle border around the entire document
        // Using absolute coordinates from page top-left corner
        $pageWidth = 210; // A4 width in mm
        $pageHeight = 297; // A4 height in mm

        $x1 = $this->margin-3;
        $y1 = $this->margin-3;
        $width = $pageWidth - (2 * $this->margin-5);  // Total width minus both margins
        $height = $pageHeight - (2 * $this->margin-5); // Total height minus both margins

        // Set line width for border
        $this->pdf->SetLineWidth(0.1);

        // Draw rectangle border using absolute coordinates from page top
        // Rect(x, y, width, height, style)
        $this->pdf->Rect($x1, $y1, $width, $height, 'D');
    }

    private function addHorizontalLine($addLineHeight = true)
    {
        $y = $this->pdf->GetY();
        $pageWidth = 210; // A4 width in mm
        $rightEdge = $pageWidth - $this->margin;
        $this->pdf->Line($this->margin, $y, $rightEdge, $y);
        if ($addLineHeight) {
            $this->pdf->Ln(2);
        }
    }

    private function addHeader()
    {
        $startY = $this->pdf->GetY();

        $this->pdf->SetFillColor(242, 242, 242);
        $this->pdf->Rect($this->margin, $startY, 210 - (2 * $this->margin), 12, 'F');

        // Left column - NFSe logo image (fixed base layout)
        $logoPath = __DIR__ . '/../assets/logo-nfse-assinatura-horizontal.png';
        if (file_exists($logoPath)) {
            $this->pdf->Image($logoPath, $this->margin, $startY, 50, 0, 'PNG', '', '', false, 300, '', false, false, 0, false, false, false);
        }

        // Center column - Main title (37.81% from HTML = ~80mm from page edge = ~70mm from margin)
        $centerX = 62; // Adjusted for 2mm margin (was 70, now 70-8=62)
        $this->pdf->SetXY($centerX, $startY);
        $this->pdf->SetFont('helvetica', 'B', 9);
        $this->pdf->Cell(50, 4, 'DANFSe v2.0', 0, 0, 'C');
        $this->pdf->SetXY($centerX, $startY + 4);
        $this->pdf->SetFont('helvetica', 'B', 9);
        $this->pdf->Cell(50, 4, 'Documento Auxiliar da NFS-e', 0, 0, 'C');

        // Right column - Municipality coat of arms (SVG) to the LEFT, text block to the RIGHT
        $rightX        = 137; // base X for the right-side header block
        $blockWidth    = 55;  // total width originally used for the right header cell
        $logoWidth     = 12;
        $gap           = 2;
        $textBlockWidth = $blockWidth - $logoWidth - $gap;
        $textX = $rightX + $logoWidth + $gap;
        $municipioUf = $this->data['localEmissao'] . ' - ' . ($this->data['emitente']['uf'] ?? '');
        $rowMunicipalityY = $startY;
        $col4X = 147;

        $this->pdf->SetXY($col4X, $startY);
        $this->pdf->SetFont('helvetica', 'B', 8);
        $this->pdf->Cell(57, 4, 'Município: ' . $municipioUf, 0, 1, 'L');
        $this->pdf->SetXY($col4X, $rowMunicipalityY += 3.5);
        $this->pdf->SetFont('helvetica', '', 6);
        $this->pdf->Cell(57, 4, 'Ambiente Gerador: ' . $this->ambienteGerador($this->data['ambGer']), 0, 1, 'L');
        $this->pdf->SetXY($col4X, $rowMunicipalityY += 3.5);
        $this->pdf->Cell(57, 4, 'Tipo de Ambiente: ' . $this->tipoAmbiente($this->data['tpAmb']), 0, 1, 'L');

        // Move Y position down for next content
        $this->pdf->SetY($startY + 12);
        $this->pdf->Ln(1);
    }

    private function addChaveAcesso()
    {
        $this->pdf->SetFont('helvetica', 'B', 7);
        $this->pdf->Cell(0, 4, 'CHAVE DE ACESSO DA NFS-e', 0, 1, 'L');
        $this->pdf->SetFont('helvetica', '', 8);
        // No border - just display the text
        $this->pdf->Cell(0, 4, $this->data['chaveAcesso'], 0, 1, 'L');
        $this->pdf->Ln(1);
    }

    private function addDadosNfse()
    {
        // Column positions matching the exact layout from screenshot
        $col1X = $this->margin; // Adjusted for 2mm margin (was 10)
        $col2X = 47; // Adjusted for 2mm margin (was 55, now 55-8=47)
        $col3X = 97; // Adjusted for 2mm margin (was 105, now 105-8=97)
        $col4X = 147; // Adjusted for 2mm margin (was 155, now 155-8=147)
        $col1W = 45;
        $col2W = 50;
        $col3W = 50;
        $col4W = 45;

        $startY = $this->pdf->GetY();

        // Chave de Acesso row - spans all columns
        $this->pdf->SetFont('helvetica', 'B', 7);
        $this->pdf->SetXY($col1X, $startY);
        $this->pdf->Cell($col1W + $col2W + $col3W + $col4W, 4, 'CHAVE DE ACESSO DA NFS-e', 0, 1, 'L');
        $this->pdf->SetFont('helvetica', '', 8);
        $this->pdf->SetXY($col1X, $startY + 4);
        $this->pdf->Cell($col1W + $col2W + $col3W + $col4W, 4, $this->data['chaveAcesso'], 0, 1, 'L');

        // First row - NFS-e headers
        $row1Y = $this->pdf->GetY();

        // QR Code positioned FIRST in 4th column (centered, larger, above all text)
        $qrUrl = 'https://www.nfse.gov.br/ConsultaPublica?tpc=1&chave=' . $this->data['chaveAcesso'];
        $qrSize = 18; // QR code size
        // Center the QR code horizontally in the 4th column
        $qrX = $col4X + ($col4W - $qrSize) / 1.5;
        // Position QR code higher above row1Y to avoid overlapping with text
        $qrY = $row1Y - 10;

        $style = array(
            'border' => 0,
            'vpadding' => 'auto',
            'hpadding' => 'auto',
            'fgcolor' => array(0, 0, 0),
            'bgcolor' => false,
            'module_width' => 1,
            'module_height' => 1
        );

        $this->pdf->write2DBarcode($qrUrl, 'QRCODE,L', $qrX, $qrY, $qrSize, $qrSize, $style, 'N');

        // Now draw the text in columns 1-3
        $this->pdf->SetFont('helvetica', 'B', 7);
        $this->pdf->SetXY($col1X, $row1Y);
        $this->pdf->Cell($col1W, 4, 'NÚMERO DA NFS-e', 0, 0, 'L');
        $this->pdf->SetXY($col2X, $row1Y);
        $this->pdf->Cell($col2W, 4, 'COMPETÊNCIA DA NFS-e', 0, 0, 'L');
        $this->pdf->SetXY($col3X, $row1Y);
        $this->pdf->Cell($col3W, 4, 'DATA E HORA DA EMISSÃO DA NFS-e', 0, 0, 'L');

        // Second row - NFS-e data
        $this->pdf->SetFont('helvetica', '', 8);
        $row2Y = $row1Y + 4;
        $this->pdf->SetXY($col1X, $row2Y);
        $this->pdf->Cell($col1W, 4, $this->data['numeroNfse'], 0, 0, 'L');
        $this->pdf->SetXY($col2X, $row2Y);
        $this->pdf->Cell($col2W, 4, $this->data['dps']['competencia'], 0, 0, 'L');
        $this->pdf->SetXY($col3X, $row2Y);
        $this->pdf->Cell($col3W, 4, $this->data['dataProcessamento'], 0, 0, 'L');
        // Empty cell for row 2, column 4 (QR code occupies this space)
        $this->pdf->SetXY($col4X, $row2Y);
        $this->pdf->Cell($col4W, 4, '', 0, 1, 'L');

        // Third row - DPS headers (4th column empty)
        $row3Y = $this->pdf->GetY();
        $this->pdf->SetFont('helvetica', 'B', 7);
        $this->pdf->SetXY($col1X, $row3Y);
        $this->pdf->Cell($col1W, 4, 'NÚMERO DA DPS', 0, 0, 'L');
        $this->pdf->SetXY($col2X, $row3Y);
        $this->pdf->Cell($col2W, 4, 'SÉRIE DA DPS', 0, 0, 'L');
        $this->pdf->SetXY($col3X, $row3Y);
        $this->pdf->Cell($col3W, 4, 'DATA E HORA DA EMISSÃO DA DPS', 0, 0, 'L');
        $this->pdf->SetXY($col4X, $row3Y);
        $this->pdf->Cell($col4W, 4, '', 0, 1, 'L');

        // Fourth row - DPS data (authenticity message in 4th column, below QR code)
        $this->pdf->SetFont('helvetica', '', 8);
        $row4Y = $row3Y + 4;
        $this->pdf->SetXY($col1X, $row4Y);
        $this->pdf->Cell($col1W, 4, $this->data['dps']['numero'], 0, 0, 'L');
        $this->pdf->SetXY($col2X, $row4Y);
        $this->pdf->Cell($col2W, 4, $this->data['dps']['serie'], 0, 0, 'L');
        $this->pdf->SetXY($col3X, $row4Y);
        $this->pdf->Cell($col3W, 4, $this->data['dps']['dataEmissao'], 0, 0, 'L');

        // Authenticity message positioned in 4th column, below QR code
        $this->pdf->SetXY($col4X, $row4Y);
        $this->pdf->SetFont('helvetica', '', 5);
        $message = 'A autenticidade desta NFS-e pode ser verificada pela leitura deste código QR ou pela consulta da chave de acesso no portal nacional da NFS-e';
        $this->pdf->MultiCell($col4W - 1, 1, $message, 0, 'L', false, 1, $col4X+5, $row4Y-4);

        // Fifth row - Emitente da NFS-e / Situação da NFS-e / Finalidade
        $row5Y = $row4Y + 4;
        $this->pdf->SetFont('helvetica', 'B', 7);
        $this->pdf->SetXY($col1X, $row5Y);
        $this->pdf->Cell($col1W, 4, 'EMITENTE DA NFS-E', 0, 0, 'L');
        $this->pdf->SetXY($col2X, $row5Y);
        $this->pdf->Cell($col2W, 4, 'SITUAÇÃO DA NFS-E', 0, 0, 'L');
        $this->pdf->SetXY($col3X, $row5Y);
        $this->pdf->Cell($col3W, 4, 'FINALIDADE', 0, 1, 'L');

        // Sixth row - data
        $this->pdf->SetFont('helvetica', '', 8);
        $row6Y = $row5Y + 4;
        $this->pdf->SetXY($col1X, $row6Y);
        $this->pdf->Cell($col1W, 4, $this->emitenteNFSe($this->data['tpEmit']), 0, 0, 'L');
        $this->pdf->SetXY($col2X, $row6Y);
        $this->pdf->Cell($col2W, 4, $this->situacaoNFSe($this->data['cStat']), 0, 0, 'L');
        $this->pdf->SetXY($col3X, $row6Y);
        $this->pdf->Cell($col3W, 4, 'NFS-e regular', 0, 1, 'L');

        $this->pdf->Ln(1);
    }

    private function addEmitente()
    {
        $col1X = $this->margin; // Adjusted for 2mm margin (was 10)
        $col2X = 47; // Adjusted for 2mm margin (was 55, now 55-8=47)
        $col3X = 97; // Adjusted for 2mm margin (was 105, now 105-8=97)
        $col4X = 147; // Adjusted for 2mm margin (was 155, now 155-8=147)
        $col1W = 45;
        $col2W = 50;
        $col3W = 50;
        $col4W = 45;

        $emit = $this->data['emitente'];
        $startY = $this->pdf->GetY();

        // Header row
        $this->pdf->SetFont('helvetica', 'B', 7);
        $this->pdf->SetXY($col1X, $startY);
        $this->pdf->Cell($col1W, 4, 'PRESTADOR / FORNECEDOR', 0, 0, 'L');

        $this->pdf->SetFont('helvetica', 'B', 6);
        $this->pdf->SetXY($col2X, $startY);
        $this->pdf->Cell($col2W, 4, 'CNPJ / CPF / NIF', 0, 0, 'L');
        $this->pdf->SetXY($col3X, $startY);
        $this->pdf->Cell($col3W, 4, 'Indicador Municipal (Inscrição)', 0, 0, 'L');
        $this->pdf->SetXY($col4X, $startY);
        $this->pdf->Cell($col4W, 4, 'Telefone', 0, 1, 'L');

        // Data row
        $this->pdf->SetFont('helvetica', '', 6);
        $this->pdf->SetXY($col1X, $startY + 4);
        $this->pdf->Cell($col1W, 4, '', 0, 0, 'L');
        $this->pdf->SetXY($col2X, $startY + 4);
        $this->pdf->Cell($col2W, 4, $emit['cnpj'], 0, 0, 'L');
        $this->pdf->SetXY($col3X, $startY + 4);
        $this->pdf->Cell($col3W, 4, $this->data['emitente']['IM'], 0, 0, 'L');
        $this->pdf->SetXY($col4X, $startY + 4);
        $this->pdf->Cell($col4W, 4, $emit['fone'], 0, 1, 'L');

        // Header row
        $row2Y = $this->pdf->GetY();
        $this->pdf->SetFont('helvetica', 'B', 6);
        $this->pdf->SetXY($col1X, $row2Y);
        $this->pdf->Cell($col1W, 4, 'Nome / Nome Empresarial', 0, 0, 'L');
        $this->pdf->SetXY($col2X, $row2Y);
        $this->pdf->Cell($col2W, 4, '', 0, 0, 'L');
        $this->pdf->SetXY($col3X, $row2Y);
        $this->pdf->Cell($col3W, 4, 'Município / Sigla UF', 0, 0, 'L');
        $this->pdf->SetXY($col4X, $row2Y);
        $this->pdf->Cell($col4W, 4, 'Código IBGE / CEP', 0, 1, 'L');

        // Data row
        $this->pdf->SetFont('helvetica', '', 6);
        $this->pdf->SetXY($col1X, $row2Y + 4);
        $this->pdf->Cell($col1W, 4, $emit['nome'], 0, 0, 'L');
        $this->pdf->SetXY($col2X, $row2Y + 4);
        $this->pdf->Cell($col2W, 4, '', 0, 0, 'L');
        $this->pdf->SetXY($col3X, $row2Y + 4);
        $this->pdf->Cell($col3W, 4, $this->data['localEmissao'] . ' / ' . $emit['uf'], 0, 0, 'L');
        $this->pdf->SetXY($col4X, $row2Y + 4);
        $this->pdf->Cell($col4W, 4, $emit['cLocEmi'] . ' / ' . $emit['cep'], 0, 1, 'L');

        $endereco = $emit['logradouro'] . ', ' . $emit['numero'] . ', ' . $emit['bairro'];
        // Header row
        $row3Y = $this->pdf->GetY();
        $this->pdf->SetFont('helvetica', 'B', 6);
        $this->pdf->SetXY($col1X, $row3Y);
        $this->pdf->Cell($col1W, 4, 'Endereço', 0, 0, 'L');
        $this->pdf->SetXY($col2X, $row3Y);
        $this->pdf->Cell($col2W, 4, '', 0, 0, 'L');
        $this->pdf->SetXY($col3X, $row3Y);
        $this->pdf->Cell($col3W, 4, '', 0, 0, 'L');
        $this->pdf->SetXY($col4X, $row3Y);
        $this->pdf->Cell($col4W, 4, 'E-mail', 0, 1, 'L');

        // Data row — endereço ocupa colunas 1 e 2 (evita sobreposição pela célula vazia)
        $this->pdf->SetFont('helvetica', '', 6);
        $this->pdf->SetXY($col1X, $row3Y + 4);
        $this->pdf->Cell($col1W + $col2W, 4, $endereco, 0, 0, 'L');
        $this->pdf->SetXY($col3X, $row3Y + 4);
        $this->pdf->Cell($col3W, 4, '', 0, 0, 'L');
        $this->pdf->SetXY($col4X, $row3Y + 4);
        $this->pdf->Cell($col4W, 4, $emit['email'], 0, 1, 'L');
        $this->pdf->Ln(1);

        $this->pdf->SetFont('helvetica', 'B', 6);
        $opSimpNacMap = [
            '1' => 'Não Optante',
            '2' => 'Optante - Microempreendedor Individual (MEI)',
            '3' => 'Optante - Microempresa ou Empresa de Pequeno Porte (ME/EPP)',
        ];
        $regApTribSNMap = [
            1 => 'Regime de apuração dos tributos federais e municipal pelo SN',
            2 => 'Regime de apuração dos tributos federais pelo SN e o ISSQN pela NFS-e conforme respectiva legislação municipal do tributo',
            3 => 'Regime de apuração dos tributos federais e municipal pela NFS-e conforme respectivas legilações federal e municipal de cada tributo',
        ];
        $opSimpNac = (string)($this->data['tributacao']['opSimpNac'] ?? '');
        $regApTribSN = (string)($this->data['tributacao']['regApTribSN'] ?? '');
        $descricaoSimplesNacional = $opSimpNacMap[$opSimpNac] ?? $opSimpNacMap['1'];
        $descricaoRegApTribSN = $regApTribSNMap[$regApTribSN] ?? '-';

        $this->pdf->SetXY($col1X, $this->pdf->GetY());
        $this->pdf->SetFont('helvetica', 'B', 6);
        $this->pdf->Cell($col1W, 4, 'Simples Nacional na Data de Competência', 0, 0, 'L');
        $this->pdf->SetXY($col3X, $this->pdf->GetY());
        $this->pdf->Cell($col3W + $col4W, 4, 'Regime de Apuração Tributária pelo SN', 0, 1, 'L');
        $rowY = $this->pdf->GetY();
        $this->pdf->SetFont('helvetica', '', 6);
        $this->pdf->SetXY($col1X, $rowY);
        $this->pdf->Cell($col1W, 4, $descricaoSimplesNacional, 0, 0, 'L');
        $this->pdf->SetXY($col3X, $rowY);
        $this->pdf->MultiCell($col3W + $col4W, 4, $descricaoRegApTribSN, 0, 'L', false, 1, $col3X, $rowY);
        $this->pdf->SetY(max($this->pdf->GetY(), $rowY + 4));
        $this->pdf->Ln(1);
    }

    private function addTomador()
    {
        $col1X = $this->margin; // Adjusted for 2mm margin (was 10)
        $col2X = 47; // Adjusted for 2mm margin (was 55, now 55-8=47)
        $col3X = 97; // Adjusted for 2mm margin (was 105, now 105-8=97)
        $col4X = 147; // Adjusted for 2mm margin (was 155, now 155-8=147)
        $col1W = 45;
        $col2W = 50;
        $col3W = 50;
        $col4W = 45;

        $toma = $this->data['tomador'];
        $startY = $this->pdf->GetY();

        // Header row
        $this->pdf->SetFont('helvetica', 'B', 7);
        $this->pdf->SetXY($col1X, $startY);
        $this->pdf->Cell($col1W, 4, 'TOMADOR / ADQUIRENTE', 0, 0, 'L');
        $this->pdf->SetXY($col2X, $startY);

        $this->pdf->SetFont('helvetica', 'B', 6);
        $this->pdf->Cell($col2W, 4, 'CNPJ / CPF / NIF', 0, 0, 'L');
        $this->pdf->SetXY($col3X, $startY);
        $this->pdf->Cell($col3W, 4, 'Indicador Municipal (Inscrição)', 0, 0, 'L');
        $this->pdf->SetXY($col4X, $startY);
        $this->pdf->Cell($col4W, 4, 'Telefone', 0, 1, 'L');

        // Data row
        $this->pdf->SetFont('helvetica', '', 6);
        $this->pdf->SetXY($col1X, $startY + 4);
        $this->pdf->Cell($col1W, 4, '', 0, 0, 'L');
        $this->pdf->SetXY($col2X, $startY + 4);
        $this->pdf->Cell($col2W, 4, $toma['cnpj'], 0, 0, 'L');
        $this->pdf->SetXY($col3X, $startY + 4);
        $this->pdf->Cell($col3W, 4, $toma['IM'], 0, 0, 'L');
        $this->pdf->SetXY($col4X, $startY + 4);
        $this->pdf->Cell($col4W, 4, $toma['fone'], 0, 1, 'L');

        // Header row
        $row2Y = $this->pdf->GetY();
        $this->pdf->SetFont('helvetica', 'B', 6);
        $this->pdf->SetXY($col1X, $row2Y);
        $this->pdf->Cell($col1W, 4, 'Nome / Nome Empresarial', 0, 0, 'L');
        $this->pdf->SetXY($col2X, $row2Y);
        $this->pdf->Cell($col2W, 4, '', 0, 0, 'L');
        $this->pdf->SetXY($col3X, $row2Y);
        $this->pdf->Cell($col3W, 4, 'Município / Sigla UF', 0, 0, 'L');
        $this->pdf->SetXY($col4X, $row2Y);
        $this->pdf->Cell($col4W, 4, 'Código IBGE / CEP', 0, 1, 'L');

        // Data row
        $municipioTomador = $this->data['localIncidencia'] . ' - ' . $this->data['emitente']['uf'];
        if (!empty($toma['municipio']) && !empty($toma['uf'])) {
            $municipioTomador = $toma['municipio'] . ' / ' . $toma['uf'];
        }

        $this->pdf->SetFont('helvetica', '', 6);
        $this->pdf->SetXY($col1X, $row2Y + 4);
        $this->pdf->Cell($col1W, 4, $toma['nome'], 0, 0, 'L');
        $this->pdf->SetXY($col2X, $row2Y + 4);
        $this->pdf->Cell($col2W, 4, '', 0, 0, 'L');
        $this->pdf->SetXY($col3X, $row2Y + 4);
        $this->pdf->Cell($col3W, 4, $municipioTomador, 0, 0, 'L');
        $this->pdf->SetXY($col4X, $row2Y + 4);
        $this->pdf->Cell($col4W, 4, $toma['cMun'] . ' / ' . $toma['cep'], 0, 1, 'L');

        $endereco = $toma['logradouro'] . ', ' . $toma['numero'];
        if (!empty($toma['complemento'])) {
            $endereco .= ', ' . $toma['complemento'];
        }
        $endereco .= ', ' . $toma['bairro'];

        // Header row
        $row3Y = $this->pdf->GetY();
        $this->pdf->SetFont('helvetica', 'B', 6);
        $this->pdf->SetXY($col1X, $row3Y);
        $this->pdf->Cell($col1W, 4, 'Endereço', 0, 0, 'L');
        $this->pdf->SetXY($col2X, $row3Y);
        $this->pdf->Cell($col2W, 4, '', 0, 0, 'L');
        $this->pdf->SetXY($col3X, $row3Y);
        $this->pdf->Cell($col3W, 4, 'E-mail', 0, 0, 'L');
        $this->pdf->SetXY($col4X, $row3Y);
        $this->pdf->Cell($col4W, 4, '', 0, 1, 'L');

        // Data row — endereço ocupa colunas 1 e 2 (evita sobreposição pela célula vazia)
        $this->pdf->SetFont('helvetica', '', 6);
        $this->pdf->SetXY($col1X, $row3Y + 4);
        $this->pdf->Cell($col1W + $col2W, 4, $endereco, 0, 0, 'L');
        $this->pdf->SetXY($col3X, $row3Y + 4);
        $this->pdf->Cell($col3W, 4, $toma['email'], 0, 0, 'L');
        $this->pdf->SetXY($col4X, $row3Y + 4);
        $this->pdf->Cell($col4W, 4, '', 0, 1, 'L');
        $this->pdf->Ln(2);

        $this->pdf->SetFont('helvetica', '', 7);

        $this->addHorizontalLine(false);
        $this->pdf->Cell(0, 4, 'DESTINATÁRIO DA OPERAÇÃO NÃO IDENTIFICADO NA NFS-e', 0, 1, 'C');

        $this->addHorizontalLine(false);
        $this->pdf->Cell(0, 4, 'INTERMEDIÁRIO DO SERVIÇO NÃO IDENTIFICADO NA NFS-e', 0, 1, 'C');
    }

    private function addServico()
    {
        $col1X = $this->margin; // Adjusted for 2mm margin (was 10)
        $col2X = 47; // Adjusted for 2mm margin (was 55, now 55-8=47)
        $col3X = 97; // Adjusted for 2mm margin (was 105, now 105-8=97)
        $col4X = 147; // Adjusted for 2mm margin (was 155, now 155-8=147)
        $col1W = 45;
        $col2W = 50;
        $col3W = 50;
        $col4W = 45;

        $serv = $this->data['servico'];
        $startY = $this->pdf->GetY();

        // Header row
        $this->pdf->SetFont('helvetica', 'B', 7);
        $this->pdf->SetXY($col1X, $startY);
        $this->pdf->Cell($col1W, 4, 'SERVIÇO PRESTADO', 0, 0, 'L');

        $this->pdf->SetFont('helvetica', 'B', 6);
        $this->pdf->SetXY($col2X, $startY);
        $this->pdf->Cell($col2W, 4, 'Código Tributação Nacional / Municipal', 0, 0, 'L');
        $this->pdf->SetXY($col3X, $startY);
        $this->pdf->Cell($col3W, 4, 'Código da NBS', 0, 0, 'L');
        $this->pdf->SetXY($col4X, $startY);
        $this->pdf->Cell($col4W, 4, 'Local da Prestação / Sigla UF / País', 0, 1, 'L');

        $dataRowY = $startY + 4;
        $codTrib = $this->truncateTextToLines($this->data['tribNac'], $col1W, 3);
        $codTribHeight = $this->pdf->getStringHeight($col1W, $codTrib);
        $localPrestacao = $this->data['localPrestacao'];

        if (!empty($this->data['emitente']['uf'])) {
            $localPrestacao .= ' / ' . $this->data['emitente']['uf'];
        }

        $this->pdf->SetFont('helvetica', '', 6);
        $this->pdf->SetXY($col1X, $startY + 4);
        $this->pdf->Ln(2);
        $this->pdf->MultiCell(
            $col1W,
            4,
            $codTrib,
            0,
            'L',
            false,
            0,
            $col1X,
            $dataRowY,
            true,
            0,
            false,
            true,
            0,
            'T',
            false
        );
        $this->pdf->SetXY($col2X, $startY + 4);
        $this->pdf->Cell($col2W, 4, $serv['codTribNac'] . ' / ' . $serv['cTribMun'], 0, 0, 'L');
        $this->pdf->SetXY($col3X, $startY + 4);
        $this->pdf->Cell($col3W, 4, $serv['cNBS'], 0, 0, 'L');
        $this->pdf->SetXY($col4X, $startY + 4);
        $this->pdf->Cell($col4W, 4, $localPrestacao . ' / Brasil', 0, 1, 'L');

        // Descrição — abaixo do bloco do código nacional (até 3 linhas)
        $row2Y = $dataRowY + $codTribHeight;
        $this->pdf->SetY($row2Y);
        $this->pdf->SetFont('helvetica', 'B', 6);
        $this->pdf->SetXY($col1X, $row2Y);
        $this->pdf->Ln(1);
        $this->pdf->Cell($col1W, 4, 'Descrição do Serviço', 0, 1, 'L');

        $descricao = str_replace(
            ["\\r\\n", "\\n", "\\r", "\r\n", "\r"],
            "\n",
            (string)$serv['descricao']
        );

        $rowY = $this->pdf->GetY();
        $this->pdf->SetFont('helvetica', '', 6);
        $this->pdf->SetXY($col1X, $rowY);
        $this->pdf->MultiCell(
            $col1W + $col2W + $col3W + $col4W,
            4,
            $descricao,
            0,
            'L',
            false,
            0,
            $col1X,
            $rowY,
            true,
            0,
            false,
            true,
            0,
            'T',
            false
        );
        $this->pdf->SetY(max($this->pdf->GetY(), $row2Y + 4) + 2);
        $this->pdf->Ln(4);
    }

    private function addTributacao()
    {
        $col1X = $this->margin; // Adjusted for 2mm margin (was 10)
        $col2X = 47; // Adjusted for 2mm margin (was 55, now 55-8=47)
        $col3X = 97; // Adjusted for 2mm margin (was 105, now 105-8=97)
        $col4X = 147; // Adjusted for 2mm margin (was 155, now 155-8=147)
        $col1W = 45;
        $col2W = 50;
        $col3W = 50;
        $col4W = 45;

        $trib = $this->data['tributacao'];
        $val = $this->data['valores'];
        $localIncidencia = $this->data['localIncidencia'];
        if (!empty($this->data['emitente']['uf'])) {
            $localIncidencia .= ' - ' . $this->data['emitente']['uf'];
        }
        $tpRetISSQNMap = [
            '1' => 'Não Retido',
            '2' => 'Retido pelo Tomador',
            '3' => 'Retido pelo Intermediário',
        ];
        $retencaoIssqn = $tpRetISSQNMap[(string)($trib['tpRetISSQN'] ?? '')] ?? '-';
        $startY = $this->pdf->GetY();

        // Header row
        $this->pdf->SetFont('helvetica', 'B', 7);
        $this->pdf->SetXY($col1X, $startY);
        $this->pdf->Cell(0, 4, 'TRIBUTAÇÃO MUNICIPAL (ISSQN)', 0, 1, 'L');

        $this->pdf->SetFont('helvetica', 'B', 6);
        $this->pdf->SetXY($col2X, $startY);
        $this->pdf->Cell($col2W, 4, 'Tipo de Tributação do ISSQN', 0, 0, 'L');
        $this->pdf->SetXY($col3X, $startY);
        $this->pdf->Cell($col3W, 4, 'Município / Sigla UF / País de Incidência do ISSQN', 0, 0, 'L');
        $this->pdf->SetXY($col4X, $startY);
        $this->pdf->Cell($col4W, 4, '', 0, 1, 'L');

        // Data row
        $this->pdf->SetFont('helvetica', '', 6);
        $this->pdf->SetXY($col1X, $startY + 4);
        $this->pdf->Cell($col1W, 4, '', 0, 0, 'L');
        $this->pdf->SetXY($col2X, $startY + 4);
        $this->pdf->Cell($col2W, 4, 'Operação Tributável', 0, 0, 'L');
        $this->pdf->SetXY($col3X, $startY + 4);
        $this->pdf->Cell($col3W, 4, $localIncidencia . ' / Brasil', 0, 0, 'L');
        $this->pdf->SetXY($col4X, $startY + 4);
        $this->pdf->Cell($col4W, 4, '', 0, 1, 'L');

        // Header row
        $row2Y = $this->pdf->GetY();
        $this->pdf->SetFont('helvetica', 'B', 6);
        $this->pdf->SetXY($col1X, $row2Y);
        $this->pdf->Cell($col1W, 4, 'BC ISSQN', 0, 0, 'L');
        $this->pdf->SetXY($col2X, $row2Y);
        $this->pdf->Cell($col2W, 4, 'Alíquota Aplicada', 0, 0, 'L');
        $this->pdf->SetXY($col3X, $row2Y);
        $this->pdf->Cell($col3W, 4, 'Retenção do ISSQN', 0, 0, 'L');
        $this->pdf->SetXY($col4X, $row2Y);
        $this->pdf->Cell($col4W, 4, 'ISSQN Apurado', 0, 1, 'L');

        // Data row
        $this->pdf->SetFont('helvetica', '', 6);
        $this->pdf->SetXY($col1X, $row2Y + 4);
        $this->pdf->Cell($col1W, 4, $val['bcIssqn'] > 0 ? 'R$ ' . number_format($val['bcIssqn'], 2, ',', '.') : '-', 0, 0, 'L');
        $this->pdf->SetXY($col2X, $row2Y + 4);
        $this->pdf->Cell($col2W, 4, $val['aliqAplicada'] > 0 ? number_format($val['aliqAplicada'], 2, ',', '.') . ' %' : '-', 0, 0, 'L');
        $this->pdf->SetXY($col3X, $row2Y + 4);
        $this->pdf->Cell($col3W, 4, $trib['tipoRetencaoISSQN'], 0, 0, 'L');
        $this->pdf->SetXY($col4X, $row2Y + 4);
        $this->pdf->Cell($col4W, 4, $val['issqnApurado'] > 0 ? 'R$ ' . number_format($val['issqnApurado'], 2, ',', '.') : '-', 0, 1, 'L');

        $this->addHorizontalLine();

        $trib = $this->data['tributacao'];

        // Header row
        $row5Y = $this->pdf->GetY();
        $this->pdf->SetFont('helvetica', 'B', 7);
        $this->pdf->SetXY($col1X, $row5Y);
        $this->pdf->Cell($col1W, 4, 'TRIBUTAÇÃO FEDERAL', 0, 1, 'L');

        $this->pdf->SetFont('helvetica', 'B', 6);
        $this->pdf->SetXY($col2X, $row5Y);
        $this->pdf->Cell($col2W, 4, 'IRRF', 0, 0, 'L');
        $this->pdf->SetXY($col3X, $row5Y);
        $this->pdf->Cell($col3W, 4, 'Contribuição Previdenciária - Retidas', 0, 0, 'L');
        $this->pdf->SetXY($col4X, $row5Y);
        $this->pdf->Cell($col4W, 4, 'Contribuições Sociais - Retidas', 0, 1, 'L');

        // Data row
        $this->pdf->SetFont('helvetica', '', 6);
        $this->pdf->SetXY($col1X, $row5Y + 4);
        $this->pdf->Cell($col1W, 4, '', 0, 1, 'L');
        $this->pdf->SetXY($col2X, $row5Y + 4);
        $this->pdf->Cell($col2W, 4, $trib['vRetIRRF'], 0, 0, 'L');
        $this->pdf->SetXY($col3X, $row5Y + 4);
        $this->pdf->Cell($col3W, 4, $trib['vRetCp'], 0, 0, 'L');
        $this->pdf->SetXY($col4X, $row5Y + 4);
        $this->pdf->Cell($col4W, 4, $trib['vRetCSLL'], 0, 1, 'L');

        // Header row
        $row6Y = $this->pdf->GetY();
        $this->pdf->SetFont('helvetica', 'B', 6);
        $this->pdf->SetXY($col1X, $row6Y);
        $this->pdf->Cell($col1W, 4, 'PIS - Débito Apuração Própria', 0, 0, 'L');
        $this->pdf->SetXY($col2X, $row6Y);
        $this->pdf->Cell($col2W, 4, 'COFINS - Débito Apuração Própria', 0, 0, 'L');
        $this->pdf->SetXY($col3X, $row6Y);
        $this->pdf->Cell($col3W, 4, 'Descrição Contrib. Sociais - Retidas', 0, 0, 'L');
        $this->pdf->SetXY($col4X, $row6Y);
        $this->pdf->Cell($col4W, 4, '', 0, 1, 'L');

        // Data row
        $this->pdf->SetFont('helvetica', '', 6);
        $this->pdf->SetXY($col1X, $row6Y + 4);
        $this->pdf->Cell($col1W, 4, $trib['vPis'], 0, 0, 'L');
        $this->pdf->SetXY($col2X, $row6Y + 4);
        $this->pdf->Cell($col2W, 4, $trib['vCofins'], 0, 0, 'L');
        $this->pdf->SetXY($col3X, $row6Y + 4);
        $this->pdf->Cell($col3W, 4, $trib['tipoRetencaoPisCofins'], 0, 0, 'L');
        $this->pdf->SetXY($col4X, $row6Y + 4);
        $this->pdf->Cell($col4W, 4, '', 0, 1, 'L');
        $this->pdf->Ln(2);

        $this->addHorizontalLine();

        // Header row
        $tribIBSCBS = $this->data['IbsCbs'];
        $row7Y = $this->pdf->GetY();
        $this->pdf->SetFont('helvetica', 'B', 7);
        $this->pdf->SetXY($col1X, $row7Y);
        $this->pdf->Cell(0, 4, 'TRIBUTAÇÃO IBS/CBS', 0, 1, 'L');

        $this->pdf->SetFont('helvetica', 'B', 6);
        $this->pdf->SetXY($col2X, $row7Y);
        $this->pdf->Cell($col2W, 4, 'CST / cClassTrib', 0, 0, 'L');
        $this->pdf->SetXY($col3X, $row7Y);
        $this->pdf->Cell($col3W, 4, 'Indicador de Operação / Código IBGE Incidência / Município Incidência / Sigla UF', 0, 0, 'L');
        $this->pdf->SetXY($col4X, $row7Y);
        $this->pdf->Cell($col4W, 4, '', 0, 0, 'L');

        // Data row
        $this->pdf->SetFont('helvetica', '', 6);
        $this->pdf->SetXY($col1X, $row7Y + 4);
        $this->pdf->Cell($col1W, 4, '', 0, 0, 'L');
        $this->pdf->SetXY($col2X, $row7Y + 4);
        $this->pdf->Cell($col2W, 4, $tribIBSCBS['CST'] . ' / ' . $tribIBSCBS['cClassTrib'], 0, 0, 'L');
        $this->pdf->SetXY($col3X, $row7Y + 4);
        $this->pdf->Cell($col3W, 4, $tribIBSCBS['cIndOp'] . ' / ' . $tribIBSCBS['cLocalidadeIncid'] . ' / ' . $tribIBSCBS['xLocalidadeIncid'] . ' / ' . $this->data['emitente']['uf'], 0, 0, 'L');
        $this->pdf->SetXY($col4X, $row7Y + 4);
        $this->pdf->Cell($col4W, 4, '', 0, 1, 'L');

        // Header row
        $row8Y = $this->pdf->GetY();
        $this->pdf->SetFont('helvetica', 'B', 6);
        $this->pdf->SetXY($col1X, $row8Y);
        $this->pdf->Cell($col1W, 4, 'Exclusões e Red. da Base de Cálculo', 0, 0, 'L');
        $this->pdf->SetXY($col2X, $row8Y);
        $this->pdf->Cell($col2W, 4, 'Base de Cálculo Após Exclusões e Reduções', 0, 0, 'L');
        $this->pdf->SetXY($col3X, $row8Y);
        $this->pdf->Cell($col3W, 4, 'Red. Alíquota IBS / Red. Alíquota CBS', 0, 0, 'L');
        $this->pdf->SetXY($col4X, $row8Y);
        $this->pdf->Cell($col4W, 4, 'Alíquota - IBS UF / IBS Mun', 0, 1, 'L');

        // Data row
        $this->pdf->SetFont('helvetica', '', 6);
        $this->pdf->SetXY($col1X, $row8Y + 4);
        $this->pdf->Cell($col1W, 4, $tribIBSCBS['exclusoesBaseCalculo'], 0, 0, 'L');
        $this->pdf->SetXY($col2X, $row8Y + 4);
        $this->pdf->Cell($col2W, 4, $tribIBSCBS['vBC'], 0, 0, 'L');
        $this->pdf->SetXY($col3X, $row8Y + 4);
        $this->pdf->Cell($col3W, 4, '- / - / -', 0, 0, 'L');
        $this->pdf->SetXY($col4X, $row8Y + 4);
        $this->pdf->Cell($col4W, 4, $tribIBSCBS['pIBSUF'] . ' / ' . $tribIBSCBS['pIBSMun'], 0, 1, 'L');

        // Header row
        $row9Y = $this->pdf->GetY();
        $this->pdf->SetFont('helvetica', 'B', 6);
        $this->pdf->SetXY($col1X, $row9Y);
        $this->pdf->Cell($col1W, 4, 'Aliq. Efetiva Municipal - IBS', 0, 0, 'L');
        $this->pdf->SetXY($col2X, $row9Y);
        $this->pdf->Cell($col2W, 4, 'Valor Apurado Municipal - IBS', 0, 0, 'L');
        $this->pdf->SetXY($col3X, $row9Y);
        $this->pdf->Cell($col3W, 4, 'Alíq. Efetiva Estadual - IBS', 0, 0, 'L');
        $this->pdf->SetXY($col4X, $row9Y);
        $this->pdf->Cell($col4W, 4, 'Valor Apurado Estadual - IBS', 0, 1, 'L');

        // Data row
        $this->pdf->SetFont('helvetica', '', 6);
        $this->pdf->SetXY($col1X, $row9Y + 4);
        $this->pdf->Cell($col1W, 4, $tribIBSCBS['pAliqEfetMun'], 0, 0, 'L');
        $this->pdf->SetXY($col2X, $row9Y + 4);
        $this->pdf->Cell($col2W, 4, $tribIBSCBS['vIBSMun'], 0, 0, 'L');
        $this->pdf->SetXY($col3X, $row9Y + 4);
        $this->pdf->Cell($col3W, 4, $tribIBSCBS['pAliqEfetUF'], 0, 0, 'L');
        $this->pdf->SetXY($col4X, $row9Y + 4);
        $this->pdf->Cell($col4W, 4, $tribIBSCBS['vIBSTot'], 0, 1, 'L');

        // Header row
        $row10Y = $this->pdf->GetY();
        $this->pdf->SetFont('helvetica', 'B', 6);
        $this->pdf->SetXY($col1X, $row10Y);
        $this->pdf->Cell($col1W, 4, 'Valor Total Apurado - IBS', 0, 0, 'L');
        $this->pdf->SetXY($col2X, $row10Y);
        $this->pdf->Cell($col2W, 4, 'Alíquota - CBS', 0, 0, 'L');
        $this->pdf->SetXY($col3X, $row10Y);
        $this->pdf->Cell($col3W, 4, 'Alíquota Efetiva - CBS', 0, 0, 'L');
        $this->pdf->SetXY($col4X, $row10Y);
        $this->pdf->Cell($col4W, 4, 'Valor Total Apurado - CBS', 0, 1, 'L');

        // Data row
        $this->pdf->SetFont('helvetica', '', 6);
        $this->pdf->SetXY($col1X, $row10Y + 4);
        $this->pdf->Cell($col1W, 4, $tribIBSCBS['vIBSTot'], 0, 0, 'L');
        $this->pdf->SetXY($col2X, $row10Y + 4);
        $this->pdf->Cell($col2W, 4, $tribIBSCBS['pCBS'], 0, 0, 'L');
        $this->pdf->SetXY($col3X, $row10Y + 4);
        $this->pdf->Cell($col3W, 4, $tribIBSCBS['pAliqEfetCBS'], 0, 0, 'L');
        $this->pdf->SetXY($col4X, $row10Y + 4);
        $this->pdf->Cell($col4W, 4, $tribIBSCBS['vCBS'], 0, 1, 'L');
        $this->pdf->Ln(2);
    }

    private function addValores()
    {
        $col1X = $this->margin; // Adjusted for 2mm margin (was 10)
        $col2X = 47; // Adjusted for 2mm margin (was 55, now 55-8=47)
        $col3X = 97; // Adjusted for 2mm margin (was 105, now 105-8=97)
        $col4X = 147; // Adjusted for 2mm margin (was 155, now 155-8=147)
        $col1W = 45;
        $col2W = 50;
        $col3W = 50;
        $col4W = 45;

        $val = $this->data['valores'];
        $tpRetISSQN = (string)($this->data['tributacao']['tpRetISSQN'] ?? '');
        $issqnRetido = in_array($tpRetISSQN, ['2', '3'], true) && $val['issqnApurado'] > 0
            ? 'R$ ' . number_format($val['issqnApurado'], 2, ',', '.')
            : '-';
        $startY = $this->pdf->GetY();

        // Header row
        $this->pdf->SetFont('helvetica', 'B', 7);
        $this->pdf->SetXY($col1X, $startY);
        $this->pdf->Cell(0, 4, 'VALOR TOTAL DA NFS-E', 0, 1, 'L');
        $this->pdf->SetXY($col2X, $startY);
        $this->pdf->Cell($col2W, 4, 'VALOR DA OPERAÇÃO / SERVIÇO', 0, 0, 'L');

        $this->pdf->SetFont('helvetica', 'B', 6);
        $this->pdf->SetXY($col3X, $startY);
        $this->pdf->Cell($col3W, 4, 'Desconto Incondicionado', 0, 0, 'L');
        $this->pdf->SetXY($col4X, $startY);
        $this->pdf->Cell($col4W, 4, 'Desconto Condicionado', 0, 0, 'L');

        // Data row
        $this->pdf->SetFont('helvetica', '', 7);
        $this->pdf->SetXY($col1X, $startY + 4);
        $this->pdf->Cell($col1W, 4, '', 0, 0, 'L');
        $this->pdf->SetXY($col2X, $startY + 4);
        $this->pdf->Cell($col2W, 4, 'R$ ' . number_format($val['valorServico'], 2, ',', '.'), 0, 0, 'L');

        $this->pdf->SetFont('helvetica', 'B', 6);
        $this->pdf->SetXY($col3X, $startY + 4);
        $this->pdf->Cell($col3W, 4, 'R$ ' . number_format($val['descIncondicionado'], 2, ',', '.'), 0, 0, 'L');
        $this->pdf->SetXY($col4X, $startY + 4);
        $this->pdf->Cell($col4W, 4, '-', 0, 1, 'L');

        // Header row
        $row2Y = $this->pdf->GetY();
        $this->pdf->SetFont('helvetica', 'B', 6);
        $this->pdf->SetXY($col1X, $row2Y);
        $this->pdf->Cell($col1W, 4, 'Total das Retenções (ISSQN / Federais)', 0, 0, 'L');
        $this->pdf->SetXY($col2X, $row2Y);

        $this->pdf->SetFont('helvetica', 'B', 7);
        $this->pdf->Cell($col2W, 4, 'VALOR LÍQUIDO DA NFS-e', 0, 0, 'L');

        $this->pdf->SetFont('helvetica', 'B', 6);
        $this->pdf->SetXY($col3X, $row2Y);
        $this->pdf->Cell($col3W, 4, 'Total do IBS/CBS', 0, 0, 'L');

        $this->pdf->SetFont('helvetica', 'B', 7);
        $this->pdf->SetXY($col4X, $row2Y);
        $this->pdf->Cell($col4W, 4, 'VALOR LÍQUIDO DA NFS-e + IBS/CBS', 0, 1, 'L');

        // Data row
        $this->pdf->SetFont('helvetica', '', 6);
        $this->pdf->SetXY($col1X, $row2Y + 4);
        $this->pdf->Cell($col1W, 4, $val['valorTotalRet'] > 0 ? 'R$ ' . number_format($val['valorTotalRet'], 2, ',', '.') : '-', 0, 0, 'L');

        $this->pdf->SetFont('helvetica', 'B', 7);
        $this->pdf->SetXY($col2X, $row2Y + 4);
        $this->pdf->Cell($col2W, 4, 'R$ ' . number_format($val['valorLiquido'], 2, ',', '.'), 0, 0, 'L');
        $this->pdf->SetXY($col3X, $row2Y + 4);
        $this->pdf->Cell($col3W, 4, $this->data['IbsCbs']['vTotIBSCBS'], 0, 0, 'L');

        $this->pdf->SetFont('helvetica', 'B', 7);
        $this->pdf->SetXY($col4X, $row2Y + 4);
        $this->pdf->Cell($col4W, 4, 'R$ ' . number_format($val['valorLiquido'], 2, ',', '.'), 0, 1, 'L');
    }

    private function addTotaisTributos()
    {
        $col1X = $this->margin; // Adjusted for 2mm margin (was 10)
        $col2X = 62; // Adjusted for 2mm margin (was 70, now 70-8=62)
        $col3X = 122; // Adjusted for 2mm margin (was 130, now 130-8=122)
        $col1W = 60;
        $col2W = 60;
        $col3W = 60;

        $trib = $this->data['tributacao'];
        $startY = $this->pdf->GetY();

        $this->pdf->SetFont('helvetica', 'B', 7);
        $this->pdf->Cell(0, 4, 'INFORMAÇÕES COMPLEMENTARES', 0, 1, 'L');
        $this->pdf->Ln(3);

        $this->pdf->SetFont('helvetica', '', 8);
        $this->pdf->Cell(0, 4, 'Totais aproximados dos Tributos cfe. Lei n° 12.741/2012: Federais: R$ ' . $trib['pTotTribFed'] . '; Estaduais: R$ ' . $trib['pTotTribEst'] . '; Municipais: R$ ' . $trib['pTotTribMun'] . ';', 0, 1, 'L');
        $this->pdf->Ln(1);
        $this->pdf->MultiCell(0, 4, $this->data['servico']['infoComplementar'], 0, 'L', false, 1);
        $this->pdf->Ln(1);

        if (isset($this->destacaRetencaoIrrf) && $this->destacaRetencaoIrrf) {
            $this->pdf->Cell(0, 4, 'Retenção IRRF no total de ' . $trib['vRetIRRF'], 0, 1, 'L');
            $this->pdf->Ln(1);
        }
    }

    private function addCanhoto(): void
    {
        $x = $this->margin;
        $wTotal = 210 - (2 * $this->margin);
        $w1 = 55;
        $w2 = 70;
        $w3 = $wTotal - ($w1 + $w2);

        $hHead = 5; // altura do cabecalho
        $hBody = 8; // altura da linha de conteudo

        $this->pdf->Ln(10);

        // CABECALHO
        $this->pdf->SetFont('helvetica', 'B', 7);
        $this->pdf->SetX($x);
        $this->pdf->Cell($w1, $hHead, 'DATA CIENTIFICAÇÃO:', 1, 0, 'L');
        $this->pdf->Cell($w2, $hHead, 'IDENTIFICAÇÃO E ASSINATURA', 1, 0, 'L');
        $this->pdf->Cell($w3, $hHead, 'N° NFS-e / CHAVE NFS-e', 1, 1, 'L');

        $y = $this->pdf->GetY();
        $this->pdf->SetFont('helvetica', '', 6);

        $this->pdf->SetXY($x, $y);
        $this->pdf->Cell($w1, $hBody / 2, '', 1, 0, 'L');
        $this->pdf->SetXY($x + $w1, $y);
        $this->pdf->Cell($w2, $hBody / 2, '', 1, 0, 'L');

        $infoUltimaColuna = ($this->data['numeroNfse'] ?? '-') . ' / ' . ($this->data['chaveAcesso'] ?? '-');
        $this->pdf->MultiCell($w3, $hBody / 2, $infoUltimaColuna, 1, 'L', false, 1, $x + $w1 + $w2, $y, true);

        $this->pdf->SetY(max($this->pdf->GetY(), $y + $hBody));
        $this->pdf->Ln(1);
    }

    private function formatCnpjCpf($value)
    {
        $value = preg_replace('/\D/', '', $value);
        if (strlen($value) == 14) {
            return substr($value, 0, 2) . '.' . substr($value, 2, 3) . '.' . substr($value, 5, 3) . '/' . substr($value, 8, 4) . '-' . substr($value, 12, 2);
        } elseif (strlen($value) == 11) {
            return substr($value, 0, 3) . '.' . substr($value, 3, 3) . '.' . substr($value, 6, 3) . '-' . substr($value, 9, 2);
        }
        return $value;
    }

    private function formatCep($value)
    {
        $value = preg_replace('/\D/', '', $value);
        if (strlen($value) == 8) {
            return substr($value, 0, 5) . '-' . substr($value, 5, 3);
        }
        return $value;
    }

    private function formatPhone($value)
    {
        $value = preg_replace('/\D/', '', $value);
        if (strlen($value) == 11) {
            return '(' . substr($value, 0, 2) . ') ' . substr($value, 2, 5) . '-' . substr($value, 7, 4);
        } elseif (strlen($value) == 10) {
            return '(' . substr($value, 0, 2) . ') ' . substr($value, 2, 4) . '-' . substr($value, 6, 4);
        }
        return $value;
    }

    private function formatIBGE($value) {
        $value = preg_replace('/\D/', '', (string) $value);

        if (strlen($value) === 7) {
            return substr($value, 0, 2) . '.' . substr($value, 2, 5);
        }

        return $value;
    }

    private function formatNBS($value) {
        $value = preg_replace('/\D/', '', (string) $value);

        if (strlen($value) === 9) {
            return substr($value, 0, 1) . '.'
                . substr($value, 1, 4) . '.'
                . substr($value, 5, 2) . '.'
                . substr($value, 7, 2);
        }

        return $value;
    }

    private function formatDate($value)
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $value, $matches)) {
            return $matches[3] . '/' . $matches[2] . '/' . $matches[1];
        }
        return $value;
    }

    private function formatDateTime($value)
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2}):(\d{2})/', $value, $matches)) {
            return $matches[3] . '/' . $matches[2] . '/' . $matches[1] . ' ' . $matches[4] . ':' . $matches[5] . ':' . $matches[6];
        }
        return $value;
    }

    private function truncateTextToLines(string $text, float $width, int $maxLines, float $lineHeight = 4, string $suffix = '...'): string
    {
        $maxHeight = $maxLines * $lineHeight;
        if ($this->pdf->getStringHeight($width, $text) <= $maxHeight) {
            return $text;
        }

        $len = mb_strlen($text);
        while ($len > mb_strlen($suffix)) {
            $truncated = mb_substr($text, 0, $len) . $suffix;
            if ($this->pdf->getStringHeight($width, $truncated) <= $maxHeight) {
                return $truncated;
            }
            $len--;
        }

        return $suffix;
    }

    private function formatCodTribNac($value)
    {
        $value = preg_replace('/\D/', '', $value);
        if (strlen($value) == 6) {
            return substr($value, 0, 2) . '.' . substr($value, 2, 2) . '.' . substr($value, 4, 2);
        }
        return $value;
    }

    private function formatCodTribMun($value) {
        $value = preg_replace('/\D/', '', (string) $value);

        if (strlen($value) === 9) {
            return substr($value, 0, 2) . '.'
                . substr($value, 2, 2) . '.'
                . substr($value, 4, 2) . '.'
                . substr($value, 6, 3);
        }

        return $value;
    }

    private function emitenteNFSe($cTpEmit): string {
        // NFSe/infNFSe/DPS/infDPS/tpEmit
        // 1 - Prestador; 2 - Tomador; 3 - Intermediário;
        $tpEmit = ['1' => 'Prestador', '2' => 'Tomador', '3' => 'Intermediário'];

        return $tpEmit[$cTpEmit] ?? ($cTpEmit !== '' ? "tpEmit $cTpEmit" : '-');
    }

    private function situacaoNFSe($cStat): string {
        // NFSe/infNFSe/cStat
        $cStat = (string) $cStat;
        $situacoes = [
            '100' => 'NFS-e Gerada',
            '101' => 'Cancelamento homologado',
            '102' => 'NFS-e de Decisão Judicial ou Administrativa',
            '103' => 'NFS-e Avulsa',
            '107' => 'NFS-e MEI',
            '110' => 'Uso denegado',
            '150' => 'Autorizado fora do prazo',
            '301' => 'Uso denegado',
            '302' => 'Uso denegado',
        ];

        return $situacoes[$cStat] ?? ($cStat !== '' ? "cStat $cStat" : '-');
    }

    private function finalidadeNFSe($cFinNFSe): string {
        // NFSe/infNFSe/DPS/infDPS/IBSCBS/finNFSe
        $finNFSe = ['0' => 'NFS-e regular'];

        return $finNFSe[$cFinNFSe] ?? ($cFinNFSe !== '' ? "finNFSe $cFinNFSe" : '-');
    }

    private function ambienteGerador($cAmbGer): string {
        $ambGer = ['1' => 'Sistema Próprio do Município', '2' => 'SEFIN Nacional'];
        return $ambGer[$cAmbGer] ?? ($cAmbGer !== '' ? "ambGer $cAmbGer" : '-');
    }

    private function tipoAmbiente($cTpAmb): string {
        $tpAmb = ['1' => 'Produção', '2' => 'Homologação'];
        return $tpAmb[$cTpAmb] ?? ($cTpAmb !== '' ? "tpAmb $cTpAmb" : '-');
    }

    private function tipoRetencaoISSQN($cTpRetISSQN): string {
        // Tipo de retencao do ISSQN:
        // 1 - Não Retido;
        // 2 - Retido pelo Tomador;
        // 3 - Retido pelo Intermediario;

        $tpRetISSQN = '-';
        if (is_numeric($cTpRetISSQN)) {
            if ($cTpRetISSQN == 1) {
                $tpRetISSQN = 'Não Retido';
            } elseif ($cTpRetISSQN == 2) {
                $tpRetISSQN = 'Retido pelo Tomador';
            } elseif ($cTpRetISSQN == 3) {
                $tpRetISSQN = 'Retido pelo Intermediario';
            }
        }

        return $tpRetISSQN;
    }

    private function retencaoPisCofins($cTpRetPisCofins): string {
        // Tipo de retenção ao do PIS/COFINS:
        // 0 - PIS/COFINS/CSLL Não Retidos
        // 1 - PIS/COFINS Retido
        // 2 - PIS/COFINS Não Retido
        // 3 - PIS/COFINS/CSLL Retidos
        // 4 - PIS/COFINS Retidos, CSLL Não Retido
        // 5 - PIS Retido, COFINS/CSLL Não Retido
        // 6 - COFINS Retido, PIS/CSLL Não Retido
        // 7 - PIS Não Retido, COFINS/CSLL Retidos
        // 8 - PIS/COFINS Não Retidos, CSLL Retido
        // 9 - COFINS Não Retido, PIS/CSLL Retidos

        $tpRetPisCofins = '-';
        if (is_numeric($cTpRetPisCofins)) {
            if ($cTpRetPisCofins == 0) {
                $tpRetPisCofins = '0 - PIS/COFINS/CSLL Não Retidos';
            } elseif ($cTpRetPisCofins == 1) {
                $tpRetPisCofins = '1 - PIS/COFINS Retido';
            } elseif ($cTpRetPisCofins == 2) {
                $tpRetPisCofins = '2 - PIS/COFINS Não Retido';
            } elseif ($cTpRetPisCofins == 3) {
                $tpRetPisCofins = '3 - PIS/COFINS/CSLL Retidos';
            } elseif ($cTpRetPisCofins == 4) {
                $tpRetPisCofins = '4 - PIS/COFINS Retidos, CSLL Não Retido';
            } elseif ($cTpRetPisCofins == 5) {
                $tpRetPisCofins = '5 - PIS Retido, COFINS/CSLL Não Retido';
            } elseif ($cTpRetPisCofins == 6) {
                $tpRetPisCofins = '6 - COFINS Retido, PIS/CSLL Não Retido';
            } elseif ($cTpRetPisCofins == 7) {
                $tpRetPisCofins = '7 - PIS Não Retido, COFINS/CSLL Retidos';
            } elseif ($cTpRetPisCofins == 8) {
                $tpRetPisCofins = '8 - PIS/COFINS Não Retidos, CSLL Retido';
            } elseif ($cTpRetPisCofins == 9) {
                $tpRetPisCofins = '9 - COFINS Não Retido, PIS/CSLL Retidos';
            }
        }

        return $tpRetPisCofins;
    }
}

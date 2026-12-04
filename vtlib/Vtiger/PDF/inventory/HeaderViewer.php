<?php
/*+**********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 ************************************************************************************/
include_once dirname(__FILE__) . '/../viewers/HeaderViewer.php';

/**
 * Shared header for Quotes, SalesOrder, Invoice and PurchaseOrder PDFs:
 * company block (left), customer/reference boxes (center), title + dates +
 * addresses (right).
 */
class Vtiger_PDF_InventoryHeaderViewer extends Vtiger_PDF_HeaderViewer {

	function totalHeight($parent) {
		$height = 100;

		if($this->onEveryPage) return $height;
		if($this->onFirstPage && $parent->onFirstPage()) $height;
		return 0;
	}

	function display($parent) {
		$pdf = $parent->getPDF();
		$headerFrame = $parent->getHeaderFrame();
		if(!$this->model) return;

		$headerColumnWidth = $headerFrame->w/3.0;
		$modelColumns = $this->model->get('columns');

		// Column 1: logo, company name and details
		$modelColumnLeft = $modelColumns[0];

		// Skip the logo when the file is missing so the header does not break
		if(!empty($modelColumnLeft['logo']) && is_file($modelColumnLeft['logo'])) {
			list($imageWidth, $imageHeight) = $parent->getimagesize($modelColumnLeft['logo']);
			//division because of mm to px conversion
			$w = min($imageWidth/3, 60);
			$h = min($imageHeight/3, 30);
			$pdf->Image($modelColumnLeft['logo'], $headerFrame->x, $headerFrame->y, $w, $h);
		}
		$imageHeightInMM = 30;

		$pdf->SetFont('freeserif', 'B');
		$contentHeight = $pdf->GetStringHeight($modelColumnLeft['summary'], $headerColumnWidth);
		$pdf->MultiCell($headerColumnWidth, $contentHeight, $modelColumnLeft['summary'], 0, 'L', 0, 1,
			$headerFrame->x, $headerFrame->y+$imageHeightInMM+2);

		$pdf->SetFont('freeserif', '');
		$contentHeight = $pdf->GetStringHeight($modelColumnLeft['content'], $headerColumnWidth);
		$pdf->MultiCell($headerColumnWidth, $contentHeight, $modelColumnLeft['content'], 0, 'L', 0, 1,
			$headerFrame->x, $pdf->GetY());

		// Column 2: label/value boxes
		$offsetX = 5;
		$pdf->SetY($headerFrame->y);
		$offsetY = 8;
		foreach($modelColumns[1] as $label => $value) {
			if(empty($value)) continue;
			$pdf->SetFont('freeserif', 'B');
			$pdf->SetFillColor(205,201,201);
			$pdf->MultiCell($headerColumnWidth-$offsetX, 7, $label, 1, 'C', 1, 1,
				$headerFrame->x+$headerColumnWidth+$offsetX, $pdf->GetY()+$offsetY);

			$pdf->SetFont('freeserif', '');
			$pdf->MultiCell($headerColumnWidth-$offsetX, 7, $value, 1, 'C', 0, 1,
				$headerFrame->x+$headerColumnWidth+$offsetX, $pdf->GetY());
			$offsetY = 2;
		}

		// Column 3: title, dates, addresses
		$offsetX = 10;
		$colX = $headerFrame->x+$headerColumnWidth*2.0+$offsetX;
		$colW = $headerColumnWidth-$offsetX;

		$pdf->SetFont('freeserif', 'B');
		$contentWidth = $pdf->GetStringWidth($this->model->get('title'));
		$contentHeight = $pdf->GetStringHeight($this->model->get('title'), $contentWidth);

		$roundedRectX = $headerFrame->w+$headerFrame->x-$contentWidth*2.0;
		$roundedRectW = $contentWidth*2.0;
		$pdf->RoundedRect($roundedRectX, 10, $roundedRectW, 10, 3, '1111', 'DF', array(), array(205,201,201));

		$contentX = $roundedRectX + (($roundedRectW - $contentWidth)/2.0);
		$pdf->MultiCell($contentWidth*2.0, $contentHeight, $this->model->get('title'), 0, 'R', 0, 1,
			$contentX-$contentWidth, $headerFrame->y+2);

		$offsetY = 6;
		foreach($modelColumns[2] as $label => $value) {
			if(is_array($value)) {
				$pdf->SetFont('freeserif', '');
				foreach($value as $l => $v) {
					$pdf->MultiCell($colW, 7, sprintf('%s: %s', $l, $v), 1, 'C', 0, 1, $colX, $pdf->GetY()+$offsetY);
					$offsetY = 0;
				}
			} else {
				$offsetY = 1;
				$pdf->SetFont('freeserif', 'B');
				$pdf->SetFillColor(205,201,201);
				$pdf->MultiCell($colW, 7, $label, 1, 'L', 1, 1, $colX, $pdf->GetY()+$offsetY);

				$pdf->SetFont('freeserif', '');
				$pdf->MultiCell($colW, 7, $value, 1, 'L', 0, 1, $colX, $pdf->GetY());
			}
		}
		$pdf->setFont('freeserif', '');

		// Add the border cell at the end
		// This is required to reset Y position for next write
		$pdf->MultiCell($headerFrame->w, $headerFrame->h-$headerFrame->y, "", 0, 'L', 0, 1, $headerFrame->x, $headerFrame->y);
	}

}

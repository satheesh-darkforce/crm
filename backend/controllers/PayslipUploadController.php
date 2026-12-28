<?php

namespace backend\controllers;

use backend\models\Developer;
use backend\models\UploadPayslip;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use Yii;
use yii\data\ActiveDataProvider;
use yii\helpers\Html;
use yii\web\NotFoundHttpException;
use yii\web\Response;
use yii\web\UploadedFile;

class PayslipUploadController extends Controller
{
    /** Full pages get the HR module stylesheet and script. */
    public function render($view, $params = []): string
    {
        \backend\assets\HrAsset::register($this->getView());
        return parent::render($view, $params);
    }

    /**
     * Admin list — matches Yii1 uploadpayslip/admin.
     * Filters: month_year (YYYY-MM).
     */
    public function actionIndex(): string
    {
        $query = UploadPayslip::find()->orderBy(['month_year' => SORT_DESC]);

        $monthYear = Yii::$app->request->get('month_year');
        if (!empty($monthYear)) {
            $start = date('Y-m-01', strtotime($monthYear));
            $end   = date('Y-m-t', strtotime($monthYear));
            $query->andWhere(['between', 'month_year', $start, $end]);
        }

        $dataProvider = new ActiveDataProvider([
            'query'      => $query,
            'pagination' => ['pageSize' => 10],
        ]);

        return $this->render('index', compact('dataProvider', 'monthYear'));
    }

    /**
     * Validate an uploaded payslip sheet before it is accepted. Returns a list of
     * HTML-safe error messages; an empty list means the sheet passed every check.
     *
     * Checks performed:
     *  - "EMP CODE" header is present (row-level checks are skipped without it);
     *  - every value in a numeric column is actually numeric (no stray text);
     *  - no numeric column holds a negative value;
     *  - no duplicate serial numbers (serial column, when present);
     *  - no duplicate employee codes (EMP CODE column).
     *
     * @param \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet
     * @return string[]
     */
    private function validatePayslipSheet($sheet): array
    {
        $errors = [];

        $normaliseHeader = static function ($v): string {
            if (!is_string($v)) { return ''; }
            $v = preg_replace('/^\xEF\xBB\xBF/u', '', $v);   // strip UTF-8 BOM
            $v = preg_replace('/\s+/u', ' ', trim($v));      // collapse whitespace
            return strtoupper($v);
        };

        $highestCol = $sheet->getHighestColumn();
        $lastCol    = Coordinate::columnIndexFromString($highestCol);
        $lastRow    = $sheet->getHighestRow();
        $maxRows    = min($lastRow, 1000);

        // Map every column letter to its normalised header, and locate the
        // EMP CODE and serial-number columns.
        $colHeader   = [];
        $empCodeCol  = null;
        $serialCol   = null;
        $serialNames = ['S.NO', 'SL.NO', 'S NO', 'SL NO', 'SR.NO', 'SR NO',
                        'SNO', 'SLNO', 'SERIAL', 'SERIAL NO', 'SERIAL NUMBER', '#'];
        $empNameCol  = null;
        for ($ci = 0; $ci < $lastCol; $ci++) {
            $col = Coordinate::stringFromColumnIndex($ci + 1);
            $h   = $normaliseHeader($sheet->getCell($col . '1')->getValue());
            $colHeader[$col] = $h;
            if ($h === 'EMP CODE') { $empCodeCol = $col; }
            if ($h === 'EMP NAME') { $empNameCol = $col; }
            if ($serialCol === null && in_array($h, $serialNames, true)) { $serialCol = $col; }
        }

        if ($empCodeCol === null) {
            $errors[] = 'Column name "EMP CODE" missing or incorrect in your file. '
                . 'Headers detected: ' . Html::encode(implode(' | ', array_filter(array_values($colHeader))));
            return $errors;
        }

        // Fall back to column A as the serial column when it isn't the EMP CODE
        // column and no named serial header was found (the standard layout is
        // S.NO | EMP CODE | EMP NAME | …).
        if ($serialCol === null && isset($colHeader['A']) && 'A' !== $empCodeCol && $colHeader['A'] !== '') {
            $serialCol = 'A';
        }

        $seenEmp    = [];   // normalised emp code => first row it appeared on
        $seenSerial = [];   // serial value       => first row it appeared on

        for ($row = 2; $row <= $maxRows; $row++) {
            // Decide whether this row carries real data, and read its EMP CODE up
            // front. A row holding only a running serial number is treated as blank
            // so trailing filler rows don't trip the "missing code" check.
            $rowHasData = false;
            foreach ($colHeader as $col => $h) {
                if ($h === '' || $col === $serialCol) { continue; }
                $v = $sheet->getCell($col . $row)->getValue();
                if ($v !== '' && $v !== null && !(is_string($v) && trim($v) === '')) {
                    $rowHasData = true;
                    break;
                }
            }
            $empRaw   = $sheet->getCell($empCodeCol . $row)->getValue();
            $empEmpty = ($empRaw === '' || $empRaw === null || (is_string($empRaw) && trim($empRaw) === ''));

            // A trailing "TOTAL" / summary row carries aggregate numbers but no
            // employee code — it is not a real employee record, so skip every
            // row-level check for it (missing code, duplicates, numeric, negative).
            // Detected as: empty EMP CODE together with an empty EMP NAME or a name
            // that reads like a total ("TOTAL", "GRAND TOTAL", "SUB TOTAL", …).
            if ($empEmpty) {
                $nameRaw  = $empNameCol !== null ? $sheet->getCell($empNameCol . $row)->getValue() : '';
                $nameNorm = is_string($nameRaw) ? strtoupper(trim($nameRaw)) : (string)$nameRaw;
                if ($nameNorm === '' || strpos($nameNorm, 'TOTAL') !== false) {
                    continue;
                }
            }

            // A data row with no employee code is a hard error — nothing can be
            // matched to an employee, so the whole upload is rejected.
            if ($rowHasData && $empEmpty) {
                $errors[] = "Employee code (EMP CODE) is missing in row {$row}.";
            }

            foreach ($colHeader as $col => $h) {
                if ($h === '') { continue; }
                $cellValue = $sheet->getCell($col . $row)->getValue();

                // Duplicate serial number.
                if ($col === $serialCol) {
                    if ($cellValue !== '' && $cellValue !== null) {
                        $key = is_string($cellValue) ? trim($cellValue) : $cellValue;
                        if (isset($seenSerial[$key])) {
                            $errors[] = 'Duplicate serial number (' . Html::encode((string)$key)
                                . ") in rows {$seenSerial[$key]} and {$row}.";
                        } else {
                            $seenSerial[$key] = $row;
                        }
                    }
                    continue;
                }

                // Duplicate employee code.
                if ($col === $empCodeCol) {
                    if ($cellValue !== '' && $cellValue !== null) {
                        $key = is_string($cellValue) ? strtoupper(trim($cellValue)) : $cellValue;
                        if (isset($seenEmp[$key])) {
                            $errors[] = 'Duplicate employee code (' . Html::encode((string)$key)
                                . ") in rows {$seenEmp[$key]} and {$row}.";
                        } else {
                            $seenEmp[$key] = $row;
                        }
                    }
                    continue;
                }

                // Text columns are not numeric-validated.
                if ($h === 'EMP NAME') { continue; }

                // Numeric columns: must be numeric and non-negative.
                if (is_string($cellValue)) {
                    $cellValue = str_replace(',', '', $cellValue);
                }
                if ($cellValue !== '' && $cellValue !== null) {
                    if (!is_numeric($cellValue)) {
                        $errors[] = "Column {$h} Row {$row} has a non-numeric value ("
                            . Html::encode((string)$cellValue) . ').';
                    } elseif ((float)$cellValue < 0) {
                        $errors[] = "Column {$h} Row {$row} has a negative value ("
                            . Html::encode((string)$cellValue) . ').';
                    }
                }
            }
        }

        return $errors;
    }

    /**
     * Bulk CSV upload — matches Yii1 uploadpayslip/create.
     * Reads EMP CODE column from CSV, collects developer user IDs, saves file.
     */
    public function actionCreate(): string|Response
    {
        $model = new UploadPayslip();

        if (Yii::$app->request->isPost) {
            $model->load(Yii::$app->request->post());

            // Set month to last day of selected month (per Yii1 behaviour)
            if (!empty($model->month_year)) {
                $model->month_year = date('Y-m-t', strtotime($model->month_year));
            }

            $file = UploadedFile::getInstance($model, 'file_path');

            if ($file && !in_array(strtolower((string) $file->extension), ['csv', 'xls', 'xlsx'], true)) {
                Yii::$app->session->setFlash('error', 'Upload the payslip sheet as CSV, XLS or XLSX.');
                return $this->render('create', compact('model'));
            }

            if ($file) {
                // Validate CSV via PhpSpreadsheet
                $spreadsheet = IOFactory::load($file->tempName);
                $sheet       = $spreadsheet->getActiveSheet();
                $lastRow     = $sheet->getHighestRow();

                // Only accept the file when every validation check passes; otherwise
                // list each problem back to the user and re-render the form.
                $errors = $this->validatePayslipSheet($sheet);
                if (!empty($errors)) {
                    Yii::$app->session->setFlash('error', nl2br(implode("\n", $errors)));
                    return $this->render('create', compact('model'));
                }

                // Save file
                $dir = Yii::getAlias('@backend/web/uploads/upload_payslip/');
                if (!is_dir($dir)) {
                    mkdir($dir, 0750, true);
                }
                $filename = preg_replace('/[^0-9-]/', '', (string) $model->month_year) . '_' . date('Y-m-d-h-i-s-A') . '.' . strtolower((string) $file->extension);
                $file->saveAs($dir . $filename);
                $model->file_path = '/uploads/upload_payslip/' . $filename;

                // Collect developer user IDs from EMP CODE column (column B)
                $developerIds = [];
                for ($row = 2; $row <= $lastRow; $row++) {
                    $empCode = $sheet->getCell('B' . $row)->getValue();
                    if (!empty($empCode) && !is_array($empCode)) {
                        $empCode   = is_string($empCode) ? strtoupper(trim($empCode)) : $empCode;
                        $developer = Developer::find()
                            ->select(['id', 'user_id', 'emp_code'])
                            ->where(['emp_code' => $empCode])
                            ->one();
                        if ($developer && !empty($developer->user_id)) {
                            $developerIds[] = json_encode($developer->user_id);
                        }
                    }
                }
                $model->developer_id = !empty($developerIds) ? json_encode($developerIds) : null;
            }

            $model->uploaded_by   = Yii::$app->user->id;
            $model->uploaded_date = date('Y-m-d H:i:s');

            if ($model->save()) {
                Yii::$app->session->setFlash('success', 'Payslip uploaded successfully.');
                return $this->redirect(['index']);
            }
        }

        return $this->render('create', compact('model'));
    }

    /**
     * Update uploaded payslip — mirrors Yii1 uploadpayslip/update.
     * Allows re-uploading a new CSV file for an existing record.
     */
    public function actionUpdate(int $id): string|Response
    {
        $model = $this->findModel($id);

        if (Yii::$app->request->isPost) {
            $model->load(Yii::$app->request->post());

            // Keep existing month_year — update only formats it for last day of month
            if (!empty($model->month_year)) {
                $model->month_year = date('Y-m-t', strtotime($model->month_year));
            }

            $file = UploadedFile::getInstance($model, 'file_path');

            if ($file && !in_array(strtolower((string) $file->extension), ['csv', 'xls', 'xlsx'], true)) {
                Yii::$app->session->setFlash('error', 'Upload the payslip sheet as CSV, XLS or XLSX.');
                return $this->render('update', compact('model'));
            }

            if ($file) {
                // Validate CSV via PhpSpreadsheet
                $spreadsheet = IOFactory::load($file->tempName);
                $sheet       = $spreadsheet->getActiveSheet();
                $lastRow     = $sheet->getHighestRow();

                // Only accept the file when every validation check passes; otherwise
                // list each problem back to the user and re-render the form.
                $errors = $this->validatePayslipSheet($sheet);
                if (!empty($errors)) {
                    Yii::$app->session->setFlash('error', nl2br(implode("\n", $errors)));
                    return $this->render('update', compact('model'));
                }

                // Save new file
                $dir = Yii::getAlias('@backend/web/uploads/upload_payslip/');
                if (!is_dir($dir)) {
                    mkdir($dir, 0750, true);
                }
                $filename = uniqid() . '_' . bin2hex(random_bytes(3)) . '.' . strtolower((string) $file->extension);
                $file->saveAs($dir . $filename);
                $model->file_path = '/uploads/upload_payslip/' . $filename;

                // Collect developer user IDs from EMP CODE column
                $developerIds = [];
                for ($row = 2; $row <= $lastRow; $row++) {
                    $empCode = $sheet->getCell('B' . $row)->getValue();
                    if (!empty($empCode) && !is_array($empCode)) {
                        $empCode   = is_string($empCode) ? strtoupper(trim($empCode)) : $empCode;
                        $developer = Developer::find()
                            ->select(['id', 'user_id', 'emp_code'])
                            ->where(['emp_code' => $empCode])
                            ->one();
                        if ($developer && !empty($developer->user_id)) {
                            $developerIds[] = json_encode($developer->user_id);
                        }
                    }
                }
                $model->developer_id = !empty($developerIds) ? json_encode($developerIds) : $model->developer_id;
            } else {
                // No new file — keep existing file_path
                $model->file_path = $model->getOldAttribute('file_path');
            }

            if ($model->save()) {
                Yii::$app->session->setFlash('success', 'Payslip updated successfully.');
                return $this->redirect(['index']);
            }
        }

        return $this->render('update', compact('model'));
    }

    /**
     * View CSV contents — matches Yii1 uploadpayslip/view.
     * Reads the uploaded CSV and displays it as a table.
     */
    public function actionView(int $id): string
    {
        $model     = $this->findModel($id);
        $header    = [];
        $data      = [];
        $fileError = null;

        if (empty($model->file_path)) {
            $fileError = 'No file is attached to this payslip record.';
        } else {
            $filePath = $this->resolveFilePath($model->file_path);
            if (!$filePath) {
                $fileError = 'The uploaded file could not be located on disk (stored path: '
                           . $model->file_path . '). It may have been uploaded under the '
                           . 'legacy Yii1 system and migrated incorrectly, or it has been '
                           . 'deleted from the server.';
            } else {
                $fh     = fopen($filePath, 'r');
                $header = fgetcsv($fh) ?: [];
                while (($row = fgetcsv($fh)) !== false) {
                    if (!empty(array_filter($row))) {
                        $data[] = $row;
                    }
                }
                fclose($fh);
            }
        }

        return $this->render('view', compact('model', 'header', 'data', 'fileError'));
    }

    /**
     * Download the uploaded CSV file.
     */
    public function actionDownload(int $id): Response
    {
        $model = $this->findModel($id);

        if (empty($model->file_path)) {
            Yii::$app->session->setFlash('error', 'No file is attached to this payslip record.');
            return $this->redirect(['index']);
        }
        $path = $this->resolveFilePath($model->file_path);
        if (!$path) {
            Yii::$app->session->setFlash('error',
                'The uploaded file could not be located on disk (stored path: '
                . $model->file_path . '). It may have been removed from the server.');
            return $this->redirect(['index']);
        }
        return Yii::$app->response->sendFile($path);
    }

    /**
     * Delete only the uploaded file, keep the record — mirrors Yii1 deleteupload action.
     * AJAX endpoint: returns JSON response.
     */
    public function actionDeleteUpload(): array
    {
        Yii::$app->response->format = Response::FORMAT_JSON;

        if (!Yii::$app->request->isPost) {
            return ['status' => 0, 'msg' => 'Invalid request.'];
        }

        $id    = (int)Yii::$app->request->post('id', 0);
        $model = UploadPayslip::findOne($id);
        if (!$model) {
            return ['status' => 0, 'msg' => 'Record not found.'];
        }

        // Delete file from disk
        if ($model->file_path) {
            $path = $this->resolveFilePath($model->file_path);
            if ($path && file_exists($path)) {
                @unlink($path);
            }
        }

        $model->file_path = null;
        if ($model->save(false)) {
            return ['status' => 1, 'msg' => 'File deleted successfully.'];
        }

        return ['status' => 0, 'msg' => 'Failed to delete file.'];
    }

    /**
     * Delete payslip record.
     */
    public function actionDelete(int $id): Response
    {
        if (!Yii::$app->request->isPost) {
            throw new \yii\web\BadRequestHttpException('POST only.');
        }
        $this->findModel($id)->delete();
        Yii::$app->session->setFlash('success', 'Payslip record deleted.');
        return $this->redirect(['index']);
    }

    /**
     * View individual employee payslip — matches Yii1 uploadpayslip/viewpayslip.
     * Yii1 uses renderPartial (standalone HTML, no layout); we mirror that by
     * disabling the layout and returning the raw payslip markup so the wrapper
     * sidebar/topbar don't appear inside the popup window.
     */
    public function actionViewPayslip(int $id, string $emp_code = ''): string
    {
        $emp_code = $this->allowedEmpCode($emp_code);
        $this->layout = false;
        $model = $this->findModel($id);
        return $this->generatePayslipHtml($model, $emp_code);
    }

    /**
     * Download individual employee payslip as PDF — matches Yii1 uploadpayslip/downloadpayslip.
     */
    public function actionDownloadPayslip(int $id, string $emp_code = '')
    {
        $emp_code = $this->allowedEmpCode($emp_code);
        $model = $this->findModel($id);
        $doc   = $this->payslipData($model, $emp_code);

        $response = Yii::$app->response;
        $response->format = \yii\web\Response::FORMAT_RAW;
        $response->headers->set('Content-Type', 'application/pdf');
        $response->headers->set('Content-Disposition', 'attachment; filename="' . \backend\components\PayslipDoc::fileName($doc) . '"');
        $response->content = \backend\components\PayslipDoc::pdf($doc);
        return $response;
    }

    /**
     * Payslip HTML for one employee from the uploaded CSV (browser view, with Print / Close).
     */
    private function generatePayslipHtml(UploadPayslip $model, string $empCode): string
    {
        return \backend\components\PayslipDoc::html($this->payslipData($model, $empCode), false, true);
    }

    /**
     * The employee's row of the monthly payslip CSV, as PayslipDoc data.
     * $empCode is already limited to the user's own code by allowedEmpCode().
     */
    private function payslipData(UploadPayslip $model, string $empCode): array
    {
        $employee = $empCode !== ''
            ? Developer::find()->where(['emp_code' => $empCode])->one()
            : Developer::find()->where(['user_id' => Yii::$app->user->id])->one();
        if ($empCode === '') {
            $empCode = (string)($employee->emp_code ?? '');
        }

        $row = [];
        $filePath = $model->file_path ? $this->resolveFilePath($model->file_path) : null;
        if ($filePath && file_exists($filePath) && ($fh = fopen($filePath, 'r'))) {
            $headers = fgetcsv($fh) ?: [];
            while (($data = fgetcsv($fh)) !== false) {
                $r = [];
                foreach ($headers as $i => $header) {
                    $r[strtoupper(trim((string)$header))] = $data[$i] ?? '';
                }
                if ($empCode !== '' && isset($r['EMP CODE']) && trim($r['EMP CODE']) === $empCode) {
                    $row = $r;
                    break;
                }
            }
            fclose($fh);
        }
        if (!$row) {
            throw new NotFoundHttpException('No payslip found for this employee in ' . date('F Y', strtotime($model->month_year)) . '.');
        }

        return \backend\components\PayslipDoc::fromCsv($row, $employee, $empCode, date('Y-m-01', strtotime($model->month_year)));
    }

    /**
     * Developer portal — shows payslips for the logged-in developer.
     */
    public function actionDeveloper(): string
    {
        $userId = Yii::$app->user->id;

        $query = UploadPayslip::find()
            ->where("JSON_CONTAINS(developer_id, '\"$userId\"')")
            ->orderBy(['month_year' => SORT_DESC]);

        $dataProvider = new ActiveDataProvider([
            'query'      => $query,
            'pagination' => ['pageSize' => 10],
        ]);

        return $this->render('developer', compact('dataProvider'));
    }

    /**
     * view-payslip / download-payslip are developer defaults: anyone without upload
     * rights only ever gets their own employee code, whatever the URL says.
     */
    private function allowedEmpCode(string $empCode): string
    {
        if (\backend\components\HrAccess::canManage(['payslip-upload/index', 'payslip-upload/create', 'payslip-upload/update'])) {
            return $empCode;
        }
        $own = \backend\models\Developer::find()->select('emp_code')->where(['user_id' => Yii::$app->user->id, 'status' => 1])->scalar();
        if (!$own) {
            throw new NotFoundHttpException('Payslip not found.');
        }
        return (string)$own;
    }

    private function findModel(int $id): UploadPayslip
    {
        $model = UploadPayslip::findOne($id);
        if (!$model) {
            throw new NotFoundHttpException('Payslip upload not found.');
        }
        return $model;
    }

    /**
     * Resolve the actual file path on disk.
     * Files uploaded via Yii1 live under the Yii1 webroot; new uploads go to @backend/web.
     */
    private function resolveFilePath(string $relativePath): ?string
    {
        // Normalise the stored path — accept both "uploads/..." and "/uploads/..."
        // forms, and also paths that may have been stored with the legacy
        // Yii1 base URL accidentally prefixed.
        $rel = '/' . ltrim($relativePath, '/');
        $rel = preg_replace('#^/maestro_erp/#', '/', $rel);

        $candidates = [
            // 1) Yii2 backend/web (new uploads)
            Yii::getAlias('@backend/web') . $rel,
            // 2) Legacy Yii1 webroot — ../../../maestro_erp + /uploads/...
            dirname(Yii::getAlias('@backend'), 3) . '/maestro_erp' . $rel,
            // 3) Legacy Yii1 webroot — same parent without /maestro_erp prefix
            dirname(Yii::getAlias('@backend'), 3) . $rel,
            // 4) Path stored as already-absolute
            $relativePath,
        ];

        foreach ($candidates as $p) {
            if ($p && file_exists($p) && is_file($p)) {
                return $p;
            }
        }
        return null;
    }
}

<?php

namespace backend\controllers;

use backend\assets\ProductAsset;
use backend\components\ImageUpload;
use backend\models\Product;
use backend\models\ProductCategory;
use backend\models\ProductImage;
use Yii;
use yii\data\ActiveDataProvider;
use yii\filters\VerbFilter;
use yii\web\NotFoundHttpException;
use yii\web\Response;
use yii\web\UploadedFile;

/**
 * Product Management — the sales catalogue of products and services
 * (artificial grass, vertical gardens, plants, installation work …).
 *
 * Items live in the shared item master `delivery_product_details`; categories
 * in `product_category`. Every change is a soft change (status / is_active).
 */
class ProductController extends Controller
{
    const PAGE_SIZE = 20;

    public function behaviors(): array
    {
        return array_merge(parent::behaviors(), [
            'verbs' => [
                'class'   => VerbFilter::class,
                'actions' => [
                    'delete'          => ['POST'],
                    'toggle-active'   => ['POST'],
                    'remove-image'    => ['POST'],
                    'main-image'      => ['POST'],
                    'category-save'   => ['POST'],
                    'category-delete' => ['POST'],
                ],
            ],
        ]);
    }

    /**
     * Over post_max_size PHP drops the whole form (and its CSRF token), which would
     * end in a bare "Bad Request". Send the user back to the form with the reason.
     */
    public function beforeAction($action): bool
    {
        $req = Yii::$app->request;
        if (in_array($action->id, ['create', 'update'], true) && $req->isPost && !$_POST && !$_FILES
            && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            Yii::$app->session->setFlash('error', 'The images were too large to upload together (limit '
                . round($this->uploadBudget() / 1048576) . ' MB per save). Nothing was saved — add fewer images at a time.');
            Yii::$app->response->redirect($req->url)->send();
            return false;
        }
        return parent::beforeAction($action);
    }

    /** Full pages get the Products module stylesheet and script. */
    public function render($view, $params = []): string
    {
        ProductAsset::register($this->getView());
        return parent::render($view, $params);
    }

    // ─── Catalogue ──────────────────────────────────────────────────────────

    public function actionIndex(): string
    {
        $req    = Yii::$app->request;
        $q      = $this->cleanText($req->get('q'));
        $cat    = (int)$req->get('category_id');
        $type   = (int)$req->get('item_type');
        $active = $req->get('is_active');
        $active = in_array($active, ['0', '1'], true) ? $active : '';

        $query = Product::find()->alias('p')->with('category')->where(['p.status' => 1]);
        if ($q !== '') {
            $query->andWhere(['or',
                ['like', 'p.item_name', $q],
                ['like', 'p.product_code', $q],
                ['like', 'p.hsn_code', $q],
                ['like', 'p.short_description', $q],
            ]);
        }
        if ($cat > 0) {
            $query->andWhere(['p.category_id' => $cat]);
        } elseif ($cat === -1) {
            $query->andWhere(['p.category_id' => null]);
        }
        if (isset(Product::typeOptions()[$type])) {
            $query->andWhere(['p.item_type' => $type]);
        }
        if ($active !== '') {
            $query->andWhere(['p.is_active' => (int)$active]);
        }

        $dataProvider = new ActiveDataProvider([
            'query'      => $query,
            'pagination' => ['pageSize' => self::PAGE_SIZE],
            'sort'       => [
                'defaultOrder' => ['item_name' => SORT_ASC],
                'attributes'   => [
                    'item_name'    => ['asc' => ['p.item_name' => SORT_ASC], 'desc' => ['p.item_name' => SORT_DESC], 'label' => 'Name'],
                    'product_code' => ['asc' => ['p.product_code' => SORT_ASC], 'desc' => ['p.product_code' => SORT_DESC], 'label' => 'Code'],
                    'sale_price'   => ['asc' => ['p.sale_price' => SORT_ASC], 'desc' => ['p.sale_price' => SORT_DESC], 'label' => 'Unit price'],
                    'updated_at'   => ['asc' => ['p.updated_at' => SORT_ASC], 'desc' => ['p.updated_at' => SORT_DESC], 'label' => 'Last updated'],
                ],
            ],
        ]);

        $counts = Product::find()->where(['status' => 1])
            ->select(['total' => 'COUNT(*)', 'active' => 'SUM(is_active = 1)', 'services' => 'SUM(item_type = 2)', 'uncategorised' => 'SUM(category_id IS NULL)'])
            ->asArray()->one();

        return $this->render('index', [
            'dataProvider' => $dataProvider,
            'categories'   => ProductCategory::options(),
            'counts'       => array_map('intval', $counts ?: []),
            'filters'      => ['q' => $q, 'category_id' => $cat, 'item_type' => $type, 'is_active' => $active],
        ]);
    }

    public function actionView(int $id): string
    {
        return $this->render('view', ['model' => $this->findModel($id)]);
    }

    public function actionCreate(): string|Response
    {
        $model = new Product();
        $model->item_type    = Product::TYPE_PRODUCT;
        $model->is_active    = 1;
        $model->gst_rate     = '18';
        $model->product_code = Product::suggestCode();
        if ($cat = (int)Yii::$app->request->get('category_id')) {
            $model->category_id = $cat;
        }
        return $this->saveForm($model, 'create', 'Product added.');
    }

    public function actionUpdate(int $id): string|Response
    {
        return $this->saveForm($this->findModel($id), 'update', 'Product updated.');
    }

    /** Soft delete. Items already on delivery challans stay on those documents. */
    public function actionDelete(int $id): Response
    {
        $model = $this->findModel($id);
        $model->updateAttributes(['status' => 0, 'updated_at' => date('Y-m-d H:i:s'), 'updated_by' => (int)Yii::$app->user->id]);
        Yii::$app->session->setFlash('success', '"' . $model->item_name . '" was removed from the catalogue.');
        return $this->redirect(['index']);
    }

    /** Active ⇄ inactive. Inactive items stay in the catalogue but cannot be picked on new documents. */
    public function actionToggleActive(int $id): Response
    {
        $model = $this->findModel($id);
        $model->updateAttributes([
            'is_active'  => (int)$model->is_active ? 0 : 1,
            'updated_at' => date('Y-m-d H:i:s'),
            'updated_by' => (int)Yii::$app->user->id,
        ]);
        Yii::$app->session->setFlash('success', '"' . $model->item_name . '" is now ' . ($model->is_active ? 'active' : 'inactive') . '.');
        return $this->redirect(Yii::$app->request->post('back') === 'index' ? ['index'] : ['view', 'id' => $model->id]);
    }

    /** Removes one gallery image (?image=<id>). The file stays on disk so old PDFs keep working. */
    public function actionRemoveImage(int $id, int $image): Response
    {
        $model = $this->findModel($id);
        $this->findImage($model->id, $image)->delete();
        $model->syncMainImage();
        $model->updateAttributes(['updated_at' => date('Y-m-d H:i:s'), 'updated_by' => (int)Yii::$app->user->id]);
        Yii::$app->session->setFlash('success', 'Image removed.');
        return $this->redirect(['update', 'id' => $model->id]);
    }

    /** Makes one gallery image the main image (shown first and in lists). */
    public function actionMainImage(int $id, int $image): Response
    {
        $model = $this->findModel($id);
        $img   = $this->findImage($model->id, $image);
        $min   = (int)ProductImage::find()->where(['product_id' => $model->id])->min('sort_order');
        $img->updateAttributes(['sort_order' => $min - 1]);
        $model->syncMainImage();
        Yii::$app->session->setFlash('success', 'Main image changed.');
        return $this->redirect(['update', 'id' => $model->id]);
    }

    /**
     * JSON picker for quotation / invoice lines: active items matching ?q=.
     * Returns at most 20 rows.
     */
    public function actionSearch(): Response
    {
        $q = $this->cleanText(Yii::$app->request->get('q'));
        $query = Product::find()->with('category')->where(['status' => 1, 'is_active' => 1])->orderBy(['item_name' => SORT_ASC])->limit(20);
        if ($q !== '') {
            $query->andWhere(['or', ['like', 'item_name', $q], ['like', 'product_code', $q]]);
        }
        return $this->asJson(['results' => array_map(fn(Product $p) => $p->toPickerArray(), $query->all())]);
    }

    // ─── Categories ─────────────────────────────────────────────────────────

    public function actionCategories(): string
    {
        $categories = ProductCategory::find()->where(['status' => 1])->orderBy(['sort_order' => SORT_ASC, 'name' => SORT_ASC])->all();
        $counts = Product::find()->select(['n' => 'COUNT(*)', 'category_id'])->where(['status' => 1])
            ->andWhere(['not', ['category_id' => null]])->groupBy('category_id')->indexBy('category_id')->column();
        $edit = null;
        if ($id = (int)Yii::$app->request->get('edit')) {
            $edit = $this->findCategory($id);
        }
        return $this->render('categories', [
            'categories' => $categories,
            'counts'     => array_map('intval', $counts),
            'model'      => $edit ?? new ProductCategory(),
        ]);
    }

    public function actionCategorySave(): Response|string
    {
        $id    = (int)Yii::$app->request->post('id');
        $model = $id ? $this->findCategory($id) : new ProductCategory();
        if ($model->load(Yii::$app->request->post()) && $model->save()) {
            Yii::$app->session->setFlash('success', 'Category "' . $model->name . '" ' . ($id ? 'updated.' : 'added.'));
            return $this->redirect(['categories']);
        }
        $categories = ProductCategory::find()->where(['status' => 1])->orderBy(['sort_order' => SORT_ASC, 'name' => SORT_ASC])->all();
        $counts = Product::find()->select(['n' => 'COUNT(*)', 'category_id'])->where(['status' => 1])
            ->andWhere(['not', ['category_id' => null]])->groupBy('category_id')->indexBy('category_id')->column();
        return $this->render('categories', ['categories' => $categories, 'counts' => array_map('intval', $counts), 'model' => $model]);
    }

    /** Blocked while live products still use the category. */
    public function actionCategoryDelete(int $id): Response
    {
        $model = $this->findCategory($id);
        $n = $model->getProductCount();
        if ($n > 0) {
            Yii::$app->session->setFlash('error', '"' . $model->name . '" still has ' . $n . ' product' . ($n === 1 ? '' : 's')
                . '. Move them to another category first.');
            return $this->redirect(['categories']);
        }
        $model->updateAttributes(['status' => 0, 'updated_at' => date('Y-m-d H:i:s'), 'updated_by' => (int)Yii::$app->user->id]);
        Yii::$app->session->setFlash('success', 'Category "' . $model->name . '" removed.');
        return $this->redirect(['categories']);
    }

    // ─── Helpers ────────────────────────────────────────────────────────────

    /**
     * Bytes one form save may upload: PHP's post_max_size less 1 MB for the other
     * fields. Used by the form to stop an over-size selection before it is sent.
     */
    public function uploadBudget(): int
    {
        $bytes = function (string $v): int {
            $v = trim($v);
            $n = (int)$v;
            return match (strtolower(substr($v, -1))) {
                'g' => $n * 1024 ** 3, 'm' => $n * 1024 ** 2, 'k' => $n * 1024, default => $n,
            };
        };
        $post = $bytes((string)ini_get('post_max_size'));
        return $post > 0 ? max(0, $post - 1024 * 1024) : 0;
    }

    private function saveForm(Product $model, string $view, string $done): string|Response
    {
        $req = Yii::$app->request;
        if ($req->isPost && $model->load($req->post())) {
            $post = $req->post('Product', []);
            $model->featureList = isset($post['featureList']) && is_array($post['featureList']) ? $post['featureList'] : [];
            $model->specList    = isset($post['specList']) && is_array($post['specList']) ? $post['specList'] : [];

            if ($model->validate() && $this->checkImages($model)) {
                $model->save(false);
                $this->storeImages($model);
                Yii::$app->session->setFlash('success', $done);
                if ($req->post('after') === 'new') {
                    return $this->redirect(['create', 'category_id' => $model->category_id]);
                }
                return $this->redirect(['view', 'id' => $model->id]);
            }
        }
        return $this->render($view, ['model' => $model, 'categories' => ProductCategory::options()]);
    }

    /** Uploaded images (field "image_files[]"), ignoring empty file inputs. */
    private function uploadedImages(): array
    {
        return array_values(array_filter(UploadedFile::getInstancesByName('image_files'), fn(UploadedFile $f) => $f->error !== UPLOAD_ERR_NO_FILE));
    }

    /**
     * Checks the uploaded images before anything is saved: each must be a real
     * JPG/PNG/WebP up to 5 MB, and the product may not go over MAX_IMAGES.
     */
    private function checkImages(Product $model): bool
    {
        $files = $this->uploadedImages();
        if (!$files) {
            return true;
        }
        foreach ($files as $file) {
            $ext = strtolower((string)$file->extension);
            if ($file->error !== UPLOAD_ERR_OK || !in_array($ext, ImageUpload::ALLOWED_EXTENSIONS, true)
                || $file->size > ImageUpload::MAX_BYTES || @getimagesize($file->tempName) === false) {
                $model->addError('image', '"' . $file->name . '" is not a JPG, PNG or WebP image up to 5 MB.');
                return false;
            }
        }
        $existing = $model->isNewRecord ? 0 : (int)ProductImage::find()->where(['product_id' => $model->id])->count();
        if ($existing + count($files) > Product::MAX_IMAGES) {
            $left = max(0, Product::MAX_IMAGES - $existing);
            $model->addError('image', 'A product can have up to ' . Product::MAX_IMAGES . ' images'
                . ($existing ? ' — you can add ' . $left . ' more.' : '.'));
            return false;
        }
        return true;
    }

    /** Saves the checked uploads as gallery images after the product row exists. */
    private function storeImages(Product $model): void
    {
        if (!$this->uploadedImages()) {
            return;
        }
        $order = (int)ProductImage::find()->where(['product_id' => $model->id])->max('sort_order');
        $hasAny = ProductImage::find()->where(['product_id' => $model->id])->exists();
        $rejected = ImageUpload::save('image_files', 'products', 'product', function (string $path) use ($model, &$order, &$hasAny) {
            $img = new ProductImage(['product_id' => $model->id, 'image' => $path, 'sort_order' => $hasAny ? ++$order : 0]);
            $img->save(false);
            $hasAny = true;
        });
        if ($rejected) {
            Yii::$app->session->addFlash('warning', 'These images could not be saved: ' . implode(', ', $rejected));
        }
        $model->syncMainImage();
    }

    private function findImage(int $id, int $imageId): ProductImage
    {
        $img = ProductImage::findOne(['id' => $imageId, 'product_id' => $id]);
        if (!$img) {
            throw new NotFoundHttpException('Image not found.');
        }
        return $img;
    }

    private function cleanText($v): string
    {
        return trim(mb_substr((string)(is_scalar($v) ? $v : ''), 0, 100));
    }

    private function findModel(int $id): Product
    {
        $m = Product::findOne(['id' => $id, 'status' => 1]);
        if (!$m) {
            throw new NotFoundHttpException('Product not found.');
        }
        return $m;
    }

    private function findCategory(int $id): ProductCategory
    {
        $m = ProductCategory::findOne(['id' => $id, 'status' => 1]);
        if (!$m) {
            throw new NotFoundHttpException('Category not found.');
        }
        return $m;
    }
}

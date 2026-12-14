import Alpine from 'alpinejs';
import photoEditor from './admin/photo-editor';
import productImageUploader from './admin/product-image-uploader';
import sizeGuideEditor from './admin/size-guide-editor';
import variantPicker from './admin/variant-picker';

Alpine.data('photoEditor', photoEditor);
Alpine.data('productImageUploader', productImageUploader);
Alpine.data('sizeGuideEditor', sizeGuideEditor);
Alpine.data('variantPicker', variantPicker);

window.Alpine = Alpine;

Alpine.start();

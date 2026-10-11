export const masterDefinitions = {
    products: {
        title: '商品', endpoint: '/api/products', code: 'product_code', roles: ['ADMIN', 'OWNER', 'INPUT', 'REVIEWER'], createRoles: ['ADMIN', 'OWNER'], updateRoles: ['ADMIN', 'OWNER', 'INPUT'],
        fields: [
            ['product_code', '商品コード', 'text', true], ['name', '商品名', 'text', true], ['category_code', 'カテゴリ', 'text', true],
            ['standard_recipe_id', '標準レシピ', 'recipe', false],
            ['selling_price', '販売価格', 'decimal', true], ['tax_rate', '税率', 'decimal', true], ['active', '状態', 'boolean', true],
        ],
        defaults: { product_code: '', name: '', category_code: '', standard_recipe_id: null, selling_price: '', tax_rate: '', active: true },
    },
    ingredients: {
        title: '原材料', endpoint: '/api/ingredients', code: 'ingredient_code', roles: ['ADMIN', 'OWNER', 'BUYER', 'INPUT', 'REVIEWER'], createRoles: ['ADMIN', 'OWNER', 'BUYER'], updateRoles: ['ADMIN', 'OWNER', 'BUYER', 'INPUT'],
        fields: [
            ['ingredient_code', '原材料コード', 'text', true], ['name', '原材料名', 'text', true], ['base_unit', '基準単位', 'text', true],
            ['standard_cost', '標準原価', 'decimal', true], ['moving_avg_cost', '移動平均原価', 'decimal', true],
            ['minimum_stock', '最低在庫', 'decimal', true], ['safety_stock', '安全在庫', 'decimal', true], ['active', '状態', 'boolean', true],
        ],
        defaults: { ingredient_code: '', name: '', base_unit: '', standard_cost: '', moving_avg_cost: '', minimum_stock: '', safety_stock: '', active: true },
    },
    suppliers: {
        title: '仕入先', endpoint: '/api/suppliers', code: 'supplier_code', roles: ['ADMIN', 'OWNER', 'BUYER', 'INPUT', 'REVIEWER'], createRoles: ['ADMIN', 'OWNER', 'BUYER'], updateRoles: ['ADMIN', 'OWNER', 'BUYER'],
        fields: [
            ['supplier_code', '仕入先コード', 'text', true], ['name', '仕入先名', 'text', true], ['contact_name', '担当', 'text', false],
            ['telephone', '電話', 'text', false], ['fax_number', 'FAX', 'text', false], ['email', 'メール', 'email', false], ['active', '状態', 'boolean', true],
        ],
        defaults: { supplier_code: '', name: '', contact_name: '', telephone: '', fax_number: '', email: '', active: true },
    },
};

export function hasAnyRole(user, roles) {
    return roles.some((role) => user.roles.includes(role));
}

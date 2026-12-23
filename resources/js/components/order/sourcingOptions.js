/**
 * The order's sourcing, which the merchandiser fills in once the order is
 * created: the green columns of the costing sheet (SOURCING_GROUPS, each a
 * name picked from a list and its price) and the yellow one
 * (SOURCING_PRICES, a price alone). Prices are in US dollars. Together they
 * must match Order::SOURCING_COLUMNS.
 */
export const SOURCING_GROUPS = [
    {
        key: 'fabric',
        title: 'Fabric',
        nameLabel: 'Fabric Mill Name',
        priceLabel: 'Fabric Price',
        idField: 'fabric_mill_id',
        priceField: 'fabric_price',
        // The relation the order comes with, for the saved name.
        relation: 'fabric_mill',
        // The list in sourcing-options it picks from.
        optionsKey: 'fabric_mills',
        noun: 'fabric mill',
    },
    {
        key: 'down',
        title: 'Down',
        nameLabel: 'Down Supplier Name',
        priceLabel: 'Down Price',
        idField: 'down_supplier_id',
        priceField: 'down_price',
        relation: 'down_supplier',
        optionsKey: 'down_suppliers',
        categoryKey: 'down_category_id',
        category: 'Down',
        noun: 'supplier',
    },
    {
        key: 'zipper',
        title: 'Zipper',
        nameLabel: 'Zipper Supplier Name',
        priceLabel: 'Zipper Price',
        idField: 'zipper_supplier_id',
        priceField: 'zipper_price',
        relation: 'zipper_supplier',
        optionsKey: 'zipper_suppliers',
        categoryKey: 'zipper_category_id',
        category: 'Zipper',
        noun: 'supplier',
    },
];

/** The prices with no name: the price submitted to the buyer for the style. */
export const SOURCING_PRICES = [
    {
        key: 'fob',
        title: 'FOB',
        priceLabel: 'Submitted FOB Price',
        // As a message names it: "Enter the submitted FOB price ...".
        priceNoun: 'submitted FOB price',
        priceField: 'fob_price',
        hint: 'The FOB price per piece submitted for this style.',
    },
];

const PRICE_FIELDS = [...SOURCING_GROUPS, ...SOURCING_PRICES];

export const SOURCING_FIELDS = [
    ...SOURCING_GROUPS.flatMap((group) => [group.idField, group.priceField]),
    ...SOURCING_PRICES.map((price) => price.priceField),
];

/** "2.2000" → "2.2", so the field shows what was typed; null → "". */
function priceInput(value) {
    if (value === null || value === undefined || value === '') {
        return '';
    }

    return String(Number(value));
}

/** A saved style's sourcing as form values: ids as strings, prices without trailing zeros, "" for none. */
export function sourcingForm(style) {
    return Object.fromEntries([
        ...SOURCING_GROUPS.map((group) => [group.idField, style[group.idField] ? String(style[group.idField]) : '']),
        ...PRICE_FIELDS.map((price) => [price.priceField, priceInput(style[price.priceField])]),
    ]);
}

/** One style's form values as the API takes them: numbers, and null for none. */
export function toSourcingPayload(id, values) {
    return {
        id,
        ...Object.fromEntries([
            ...SOURCING_GROUPS.map((group) => [group.idField, values[group.idField] ? Number(values[group.idField]) : null]),
            ...PRICE_FIELDS.map(({ priceField }) => [priceField, values[priceField].trim() === '' ? null : values[priceField].trim()]),
        ]),
    };
}

const PRICE_PATTERN = /^\d{1,8}(\.\d{1,4})?$/;

/**
 * The form's errors, keyed as the server's: "styles.N.fabric_price". `form`
 * is { [styleId]: values }, `ids` the style ids in the order they are sent.
 */
export function validateSourcing(form, ids) {
    const errors = {};

    ids.forEach((id, index) => {
        PRICE_FIELDS.forEach(({ priceField, priceLabel, priceNoun }) => {
            const value = form[id][priceField].trim();
            if (value !== '' && !PRICE_PATTERN.test(value)) {
                errors[`styles.${index}.${priceField}`] = [`Enter the ${priceNoun ?? priceLabel.toLowerCase()} in US dollars, such as 2.35 (at most 4 decimals).`];
            }
        });
    });

    return errors;
}

/** How many of the seven values the style has. */
export function sourcingFilled(style) {
    return SOURCING_FIELDS.filter((field) => style[field] !== null && style[field] !== undefined && style[field] !== '').length;
}

/** "2.2000" → "$2.20"; "0.0125" → "$0.0125"; null → null. */
export function formatPrice(value) {
    if (value === null || value === undefined || value === '') {
        return null;
    }

    return Number(value).toLocaleString('en-US', {
        style: 'currency',
        currency: 'USD',
        minimumFractionDigits: 2,
        maximumFractionDigits: 4,
    });
}

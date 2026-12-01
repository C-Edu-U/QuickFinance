<?php

/*
 * Default categories created for every new user on first login.
 * Names and groups are in English (the originals came from the owner's phone
 * app in Portuguese and Spanish; migration 0010 renamed them for existing users). Each row: [name, icon, colour, group].
 * Users can rename, recolour, archive or add categories afterwards.
 */

return [
    'expense' => [
        ['Crypto loss', 'bi-graph-down-arrow', '#8b5cf6', 'Finance'],
        ['Fuel', 'bi-fuel-pump-fill', '#f43f5e', 'Transport'],
        ['Credit payment', 'bi-credit-card-2-back', '#f59e0b', 'Finance'],
        ['Bill payments', 'bi-receipt-cutoff', '#3a62f0', 'Home'],
        ['Shop expenses', 'bi-shop', '#06b6d4', 'Business'],
        ['Paperwork', 'bi-file-earmark-text', '#8b5cf6', 'Other'],
        ['Fees', 'bi-percent', '#f59e0b', 'Finance'],
        ['Credit card', 'bi-credit-card', '#fb7185', 'Finance'],
        ['Bank charges', 'bi-bank2', '#f59e0b', 'Finance'],
        ['Loan payment', 'bi-cash-stack', '#10b981', 'Finance'],
        ['Transfer', 'bi-arrow-left-right', '#06b6d4', 'Finance'],
        ['Food & drink', 'bi-cup-straw', '#10b981', 'Food'],
        ['Clothing', 'bi-bag-heart', '#2dd4a7', 'Shopping'],
        ['Fruit', 'bi-apple', '#f43f5e', 'Food'],
        ['Groceries', 'bi-cart3', '#10b981', 'Food'],
        ['Transport', 'bi-bus-front', '#10b981', 'Transport'],
        ['Housing', 'bi-house-door-fill', '#f59e0b', 'Home'],
        ['Travel', 'bi-airplane-fill', '#3a62f0', 'Travel'],
        ['Drinks', 'bi-cup-hot-fill', '#8b5cf6', 'Food'],
        ['Utilities', 'bi-droplet-fill', '#06b6d4', 'Home'],
        ['Gifts', 'bi-gift-fill', '#f43f5e', 'Other'],
        ['Education', 'bi-mortarboard-fill', '#f59e0b', 'Personal'],
        ['Vegetables', 'bi-flower1', '#10b981', 'Food'],
        ['Snacks', 'bi-egg-fried', '#f43f5e', 'Food'],
        ['Phone bill', 'bi-phone-fill', '#10b981', 'Home'],
        ['Kids', 'bi-balloon-fill', '#8b5cf6', 'Family'],
        ['Sports', 'bi-bicycle', '#06b6d4', 'Personal'],
        ['Taxes', 'bi-file-earmark-ruled', '#f43f5e', 'Finance'],
        ['Digital services', 'bi-display', '#3a62f0', 'Subscriptions'],
        ['Health', 'bi-heart-pulse-fill', '#f43f5e', 'Health'],
        ['Entertainment', 'bi-controller', '#8b5cf6', 'Leisure'],
        ['Car', 'bi-car-front-fill', '#8b5cf6', 'Transport'],
        ['Social', 'bi-people-fill', '#f59e0b', 'Leisure'],
        ['Insurance', 'bi-shield-check', '#8b5cf6', 'Finance'],
        ['Office', 'bi-pencil-fill', '#3a62f0', 'Business'],
        ['Books', 'bi-book-fill', '#3a62f0', 'Personal'],
        ['Cigarettes', 'bi-fire', '#f43f5e', 'Personal'],
        ['Pets', 'bi-heart-fill', '#fb7185', 'Family'],
        ['Beauty', 'bi-scissors', '#f43f5e', 'Personal'],
        ['Fast food', 'bi-basket2-fill', '#f59e0b', 'Food'],
    ],
    'income' => [
        ['Crypto gains', 'bi-currency-bitcoin', '#8b5cf6', 'Investment'],
        ['Loan repaid', 'bi-arrow-return-left', '#f59e0b', 'Finance'],
        ['Loan received', 'bi-credit-card-2-front', '#f59e0b', 'Finance'],
        ['Credit received', 'bi-calculator-fill', '#3a62f0', 'Finance'],
        ['Rental income', 'bi-house-check-fill', '#06b6d4', 'Passive income'],
        ['Donations', 'bi-box2-heart-fill', '#10b981', 'Other'],
        ['Dividends', 'bi-graph-up-arrow', '#10b981', 'Investment'],
        ['Reimbursement', 'bi-arrow-counterclockwise', '#8b5cf6', 'Finance'],
        ['Salary', 'bi-wallet-fill', '#f43f5e', 'Work'],
        ['Sales', 'bi-tag-fill', '#3a62f0', 'Business'],
        ['Prizes', 'bi-trophy-fill', '#f59e0b', 'Other'],
        ['Coupons', 'bi-ticket-perforated-fill', '#f43f5e', 'Other'],
        ['Other income', 'bi-grid-fill', '#fb7185', 'Other'],
    ],
];

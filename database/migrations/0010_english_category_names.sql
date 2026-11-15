-- Default category names in English, for every existing user. The 53
-- defaults were seeded with the owner's original phone-app names
-- (Portuguese and Spanish). UPDATE IGNORE leaves a category alone when the
-- user already has one with the English name.

UPDATE IGNORE categories SET name = 'Crypto loss' WHERE kind = 'expense' AND name = 'Pérdida cripto';
UPDATE IGNORE categories SET name = 'Fuel' WHERE kind = 'expense' AND name = 'Gasolina';
UPDATE IGNORE categories SET name = 'Credit payment' WHERE kind = 'expense' AND name = 'Crédito';
UPDATE IGNORE categories SET name = 'Bill payments' WHERE kind = 'expense' AND name = 'Pago servicios';
UPDATE IGNORE categories SET name = 'Shop expenses' WHERE kind = 'expense' AND name = 'Gastos del shop';
UPDATE IGNORE categories SET name = 'Paperwork' WHERE kind = 'expense' AND name = 'Trámites';
UPDATE IGNORE categories SET name = 'Fees' WHERE kind = 'expense' AND name = 'Comisiones';
UPDATE IGNORE categories SET name = 'Credit card' WHERE kind = 'expense' AND name = 'Tarjeta de créd.';
UPDATE IGNORE categories SET name = 'Bank charges' WHERE kind = 'expense' AND name = 'Banco';
UPDATE IGNORE categories SET name = 'Loan payment' WHERE kind = 'expense' AND name = 'Préstamo';
UPDATE IGNORE categories SET name = 'Transfer' WHERE kind = 'expense' AND name = 'Transferencia';
UPDATE IGNORE categories SET name = 'Food & drink' WHERE kind = 'expense' AND name = 'Comida e bebida';
UPDATE IGNORE categories SET name = 'Clothing' WHERE kind = 'expense' AND name = 'Roupas';
UPDATE IGNORE categories SET name = 'Fruit' WHERE kind = 'expense' AND name = 'Frutas';
UPDATE IGNORE categories SET name = 'Groceries' WHERE kind = 'expense' AND name = 'Fazer compra';
UPDATE IGNORE categories SET name = 'Transport' WHERE kind = 'expense' AND name = 'Transporte';
UPDATE IGNORE categories SET name = 'Housing' WHERE kind = 'expense' AND name = 'Habitação';
UPDATE IGNORE categories SET name = 'Travel' WHERE kind = 'expense' AND name = 'Viagem';
UPDATE IGNORE categories SET name = 'Drinks' WHERE kind = 'expense' AND name = 'Bebidas';
UPDATE IGNORE categories SET name = 'Utilities' WHERE kind = 'expense' AND name = 'Conta de serviço púb.';
UPDATE IGNORE categories SET name = 'Gifts' WHERE kind = 'expense' AND name = 'Presente';
UPDATE IGNORE categories SET name = 'Education' WHERE kind = 'expense' AND name = 'Educação';
UPDATE IGNORE categories SET name = 'Vegetables' WHERE kind = 'expense' AND name = 'Legumes';
UPDATE IGNORE categories SET name = 'Snacks' WHERE kind = 'expense' AND name = 'Lanches';
UPDATE IGNORE categories SET name = 'Phone bill' WHERE kind = 'expense' AND name = 'Conta de telefone';
UPDATE IGNORE categories SET name = 'Kids' WHERE kind = 'expense' AND name = 'Infantil';
UPDATE IGNORE categories SET name = 'Sports' WHERE kind = 'expense' AND name = 'Desporto';
UPDATE IGNORE categories SET name = 'Taxes' WHERE kind = 'expense' AND name = 'Imposto';
UPDATE IGNORE categories SET name = 'Digital services' WHERE kind = 'expense' AND name = 'Digital';
UPDATE IGNORE categories SET name = 'Health' WHERE kind = 'expense' AND name = 'Saúde';
UPDATE IGNORE categories SET name = 'Entertainment' WHERE kind = 'expense' AND name = 'Entretenimento';
UPDATE IGNORE categories SET name = 'Car' WHERE kind = 'expense' AND name = 'Automóvel';
UPDATE IGNORE categories SET name = 'Social' WHERE kind = 'expense' AND name = 'Social';
UPDATE IGNORE categories SET name = 'Insurance' WHERE kind = 'expense' AND name = 'Seguro';
UPDATE IGNORE categories SET name = 'Office' WHERE kind = 'expense' AND name = 'Escritório';
UPDATE IGNORE categories SET name = 'Books' WHERE kind = 'expense' AND name = 'Livro';
UPDATE IGNORE categories SET name = 'Cigarettes' WHERE kind = 'expense' AND name = 'Cigarro';
UPDATE IGNORE categories SET name = 'Pets' WHERE kind = 'expense' AND name = 'Animal de estimação';
UPDATE IGNORE categories SET name = 'Beauty' WHERE kind = 'expense' AND name = 'Beleza';
UPDATE IGNORE categories SET name = 'Fast food' WHERE kind = 'expense' AND name = 'Hamburger';
UPDATE IGNORE categories SET name = 'Crypto gains' WHERE kind = 'income' AND name = 'Ganancia BTC';
UPDATE IGNORE categories SET name = 'Loan repaid' WHERE kind = 'income' AND name = 'Devol. préstamo';
UPDATE IGNORE categories SET name = 'Loan received' WHERE kind = 'income' AND name = 'Préstamo';
UPDATE IGNORE categories SET name = 'Credit received' WHERE kind = 'income' AND name = 'Crédito';
UPDATE IGNORE categories SET name = 'Rental income' WHERE kind = 'income' AND name = 'Renda';
UPDATE IGNORE categories SET name = 'Donations' WHERE kind = 'income' AND name = 'Donação';
UPDATE IGNORE categories SET name = 'Dividends' WHERE kind = 'income' AND name = 'Dividendos';
UPDATE IGNORE categories SET name = 'Reimbursement' WHERE kind = 'income' AND name = 'Restituição';
UPDATE IGNORE categories SET name = 'Salary' WHERE kind = 'income' AND name = 'Salário';
UPDATE IGNORE categories SET name = 'Sales' WHERE kind = 'income' AND name = 'Venda';
UPDATE IGNORE categories SET name = 'Prizes' WHERE kind = 'income' AND name = 'Prêmio';
UPDATE IGNORE categories SET name = 'Coupons' WHERE kind = 'income' AND name = 'Cupão';
UPDATE IGNORE categories SET name = 'Other income' WHERE kind = 'income' AND name = 'Outro';

INSERT IGNORE INTO schema_migrations (version) VALUES ('0010_english_category_names');

# Ticket 036: 決済抽象化・Mock決済・Webhook

Ticket 035のPAYMENT_PENDING注文を前提に、`PaymentGateway` interface、`MockPaymentGateway`、payments、payment_webhook_events、署名検証と重複受信防止を実装する。カード番号等は受け取らず、決済CAPTUREDは署名済みWebhookだけを正本とする。実事業者SDKとsecret運用は対象外。

APIはpayment-session作成、Mock Webhook、決済参照を提供する。同一注文の二重決済、金額不一致、無効署名、event ID重複、期限切れを拒否する。決済反映と注文PAID化は同一transactionで行う。

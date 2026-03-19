# QA Guide: Getting Started

This guide walks through testing the APGM API from first connection to creating transactions.

## Test Environments

| Environment | When to Use | URL |
|-------------|-------------|-----|
| Heroku Review Apps | Testing features in progress (PRs) | Provided per PR |
| AWS | Testing merged features for release | `[TODO: AWS URL]` |

## Expected API Behaviour

Before testing any feature, be aware of these expectations:

- **All responses are JSON** - Even errors and crashes should return JSON, never HTML
- **No 500 errors for bad input** - Invalid user input should return 4xx with a descriptive message

If you encounter HTML responses or 500 errors for bad input, log a bug.

---

## Step 1: Verify API Connection

Before anything else, confirm you have the correct API URL.

### Health Check

The health endpoint requires **no authentication**.

```bash
curl -s https://YOUR_API_URL/api/v1/health | jq
```

**Expected Response:**
```json
{
  "status": "healthy"
}
```

---

## Step 2: Create a Merchant

A Merchant is an APG customer who has been through our onboarding process. Only **SuperGlobalAdmins** can create merchants.

```bash
curl -s -X POST https://YOUR_API_URL/api/v1/merchants \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer YOUR_API_KEY" \
  -d '{
    "client_id": "APGM-0000001",
    "name": "Test Merchant",
    "state": "Active"
  }' | jq
```

| Field | Description |
|-------|-------------|
| `client_id` | Unique identifier for the merchant (e.g. `APGM-0000001`) |
| `name` | Display name for the merchant |
| `state` | Merchant state: `Active`, `Inactive`, `Test`, `Suspended`, `Cancelled` |

**Expected Response:** `201 Created`

```json
{
  "data": {
    "id": "01jfk3x7m9n2p4q5r6s7t8u9v0",
    "client_id": "APGM-0000001",
    "name": "Test Merchant",
    "state": "Active",
    "created_at": "2025-12-16T12:00:00.000000Z",
    "updated_at": "2025-12-16T12:00:00.000000Z"
  }
}
```

| Field | Description |
|-------|-------------|
| `id` | System-generated ULID |
| `client_id` | The client ID you provided |
| `name` | The name you provided |
| `state` | The state you provided |
| `created_at` | Timestamp of creation |
| `updated_at` | Timestamp of last update |

**Not returned:** Related entities (users, customers, gateways) are not included in the response.

Save the returned `id` - you'll need it for subsequent steps.

### Verify: List All Merchants

```bash
curl -s https://YOUR_API_URL/api/v1/merchants \
  -H "Accept: application/json" \
  -H "Authorization: Bearer YOUR_API_KEY" | jq
```

You should see the merchant you just created in the list.

### Verify: View a Specific Merchant

```bash
curl -s https://YOUR_API_URL/api/v1/merchants/MERCHANT_ID \
  -H "Accept: application/json" \
  -H "Authorization: Bearer YOUR_API_KEY" | jq
```

**Expected Response:** `200 OK` with the merchant object.

### Verify: Non-existent Merchant Returns 404

```bash
curl -s https://YOUR_API_URL/api/v1/merchants/01jfk000000000000000000000 \
  -H "Accept: application/json" \
  -H "Authorization: Bearer YOUR_API_KEY" | jq
```

**Expected Response:** `404 Not Found` with a JSON error message.

---

## Step 3: Create a Gateway

A Gateway connects a merchant to a payment processor. For testing, use the **Sandbox** status - this connects to Payliance's staging environment.

> **Note:** We only have sandbox access. Creating `Active` gateways will succeed but transactions will fail.

> **Note:** A merchant can only have one active or sandbox gateway at a time. To switch between them, delete the existing one first.

```bash
curl -s -X POST https://YOUR_API_URL/api/v1/merchants/MERCHANT_ID/gateways \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer YOUR_API_KEY" \
  -d '{
    "payment_type": "ACH",
    "gateway_adapter": "payliance",
    "credentials": {
      "api_key": "SkRyaWZ0bWllcjptRFVDUVdjNU9BVm1KWklJRFVKNDFmT2phbHBXYjdBV01IRkRtYVc0TGNoUHV4ZnFBa0o5Z2gzT0Jobm1GVWp6VHhwWG9BRVVwU2NuVmk2M2U3a21tWkNtN25CU0dDSVpudW40djI2SE1yRGVPSzhrRGcyNkR3emJLZTZLYkFnNmwrTEgrczJJY3lXbC9mZWUya28xNUd1RldnNHBKd0JoYkF4a1hBc0dNeFZLRW9IOG82VTJZYjNEZ0NmRFF5c29iM2ZMcXcvcENqKzl1dnVsRkoxN0ZvRXZoQ3FmM3V2eGZQRWxLK3ZsajI3dm1ZTk1LY1ptRkw0QkxaVHhFRjRWMDZKQ2N6U292K3VNWWdNbzRNVkFmZz09"
    },
    "status": "Sandbox"
  }' | jq
```

| Field | Description |
|-------|-------------|
| `payment_type` | Payment type: `ACH` (only ACH is currently supported) |
| `gateway_adapter` | Adapter name: `payliance` |
| `credentials.api_key` | Payliance API key (use the sandbox key above for testing) |
| `status` | Gateway status: `Sandbox` (for testing), `Active`, or `Inactive` |

**Expected Response:** `201 Created`

```json
{
  "data": {
    "id": "01jfk4a8b2c3d4e5f6g7h8i9j0",
    "merchant_id": "01jfk3x7m9n2p4q5r6s7t8u9v0",
    "payment_type": "ACH",
    "gateway_adapter": "payliance",
    "status": "Sandbox",
    "created_at": "2025-12-16T12:00:00.000000Z",
    "updated_at": "2025-12-16T12:00:00.000000Z"
  }
}
```

### Verify: List Gateways for a Merchant

```bash
curl -s https://YOUR_API_URL/api/v1/merchants/MERCHANT_ID/gateways \
  -H "Accept: application/json" \
  -H "Authorization: Bearer YOUR_API_KEY" | jq
```

You should see the gateway you just created in the list.

### Verify: View a Specific Gateway

```bash
curl -s https://YOUR_API_URL/api/v1/merchants/MERCHANT_ID/gateways/GATEWAY_ID \
  -H "Accept: application/json" \
  -H "Authorization: Bearer YOUR_API_KEY" | jq
```

**Expected Response:** `200 OK` with the gateway object.

### Verify: Non-existent Gateway Returns 404

```bash
curl -s https://YOUR_API_URL/api/v1/merchants/MERCHANT_ID/gateways/01jfk000000000000000000000 \
  -H "Accept: application/json" \
  -H "Authorization: Bearer YOUR_API_KEY" | jq
```

**Expected Response:** `404 Not Found` with a JSON error message.

---

## Step 4: Create a Customer

A Customer is someone who will make payments through the merchant. Customers can be individuals or businesses.

> **Note:** Customers are scoped to merchants. A customer created under one merchant cannot be accessed under a different merchant.

### Create an Individual Customer

```bash
curl -s -X POST https://YOUR_API_URL/api/v1/merchants/MERCHANT_ID/customers \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer YOUR_API_KEY" \
  -d '{
    "type": "individual",
    "first_name": "John",
    "last_name": "Smith",
    "email": "john.smith@example.com"
  }' | jq
```

### Create a Business Customer

```bash
curl -s -X POST https://YOUR_API_URL/api/v1/merchants/MERCHANT_ID/customers \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer YOUR_API_KEY" \
  -d '{
    "type": "business",
    "business_name": "Acme Corp",
    "last_name": "Smith",
    "email": "accounts@acme.com"
  }' | jq
```

| Field | Description |
|-------|-------------|
| `type` | Customer type: `individual` or `business` |
| `first_name` | First name (optional for business) |
| `last_name` | Last name (required) |
| `business_name` | Business name (required if type is `business`) |
| `email` | Email address (optional but recommended) |
| `phone` | Phone number (optional) |
| `street_1`, `street_2`, `city`, `state_province`, `country`, `postal_code` | Address fields (optional) |

**Expected Response:** `201 Created`

```json
{
  "data": {
    "id": "01jfk5b9c3d4e5f6g7h8i9j0k1",
    "merchant_id": "01jfk3x7m9n2p4q5r6s7t8u9v0",
    "type": "individual",
    "first_name": "John",
    "last_name": "Smith",
    "business_name": null,
    "email": "john.smith@example.com",
    "phone": null,
    "street_1": null,
    "street_2": null,
    "city": null,
    "state_province": null,
    "country": null,
    "postal_code": null,
    "created_at": "2025-12-16T12:00:00.000000Z",
    "updated_at": "2025-12-16T12:00:00.000000Z"
  }
}
```

Save the returned `id` - you'll need it to create transactions.

### Verify: List Customers for a Merchant

```bash
curl -s https://YOUR_API_URL/api/v1/merchants/MERCHANT_ID/customers \
  -H "Accept: application/json" \
  -H "Authorization: Bearer YOUR_API_KEY" | jq
```

### Verify: View a Specific Customer

```bash
curl -s https://YOUR_API_URL/api/v1/merchants/MERCHANT_ID/customers/CUSTOMER_ID \
  -H "Accept: application/json" \
  -H "Authorization: Bearer YOUR_API_KEY" | jq
```

**Expected Response:** `200 OK` with the customer object.

### Verify: Non-existent Customer Returns 404

```bash
curl -s https://YOUR_API_URL/api/v1/merchants/MERCHANT_ID/customers/01jfk000000000000000000000 \
  -H "Accept: application/json" \
  -H "Authorization: Bearer YOUR_API_KEY" | jq
```

**Expected Response:** `404 Not Found` with a JSON error message.

### Verify: Customer Under Wrong Merchant Returns 404

Using a valid customer ID but under a different merchant should fail:

```bash
curl -s https://YOUR_API_URL/api/v1/merchants/DIFFERENT_MERCHANT_ID/customers/CUSTOMER_ID \
  -H "Accept: application/json" \
  -H "Authorization: Bearer YOUR_API_KEY" | jq
```

**Expected Response:** `404 Not Found` - customers are scoped to their merchant.

### Verify: Non-existent Merchant Returns 404

```bash
curl -s https://YOUR_API_URL/api/v1/merchants/01jfk000000000000000000000/customers \
  -H "Accept: application/json" \
  -H "Authorization: Bearer YOUR_API_KEY" | jq
```

**Expected Response:** `404 Not Found` with a JSON error message.

---

## Step 5: Create a Payment Method

A Payment Method stores bank account details for ACH transactions. Payment methods are scoped to customers.

The returned `id` is a **token** that can be used in future transaction requests instead of passing full bank details each time.

> **Note:** Sensitive fields (`account_number`, `routing_number`) are never returned in API responses - only `account_last4` is visible.

```bash
curl -s -X POST https://YOUR_API_URL/api/v1/merchants/MERCHANT_ID/customers/CUSTOMER_ID/payment_methods \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer YOUR_API_KEY" \
  -d '{
    "payment_type": "ACH",
    "account_type": "checking",
    "account_number": "123456789",
    "routing_number": "021000021"
  }' | jq
```

| Field | Description |
|-------|-------------|
| `payment_type` | Payment type: `ACH` |
| `account_type` | Account type: `checking` or `savings` |
| `account_number` | Bank account number |
| `routing_number` | Bank routing number |

**Expected Response:** `201 Created`

```json
{
  "data": {
    "id": "01jfk6c0d4e5f6g7h8i9j0k1l2",
    "payment_type": "ACH",
    "account_type": "checking",
    "account_last4": "6789",
    "created_at": "2025-12-16T12:00:00.000000Z",
    "updated_at": "2025-12-16T12:00:00.000000Z"
  }
}
```

Note that `account_number` and `routing_number` are not returned - only `account_last4`.

Save the returned `id` - this token can be used in future transactions.

### Verify: List Payment Methods for a Customer

```bash
curl -s https://YOUR_API_URL/api/v1/merchants/MERCHANT_ID/customers/CUSTOMER_ID/payment_methods \
  -H "Accept: application/json" \
  -H "Authorization: Bearer YOUR_API_KEY" | jq
```

### Verify: View a Specific Payment Method

```bash
curl -s https://YOUR_API_URL/api/v1/merchants/MERCHANT_ID/customers/CUSTOMER_ID/payment_methods/PAYMENT_METHOD_ID \
  -H "Accept: application/json" \
  -H "Authorization: Bearer YOUR_API_KEY" | jq
```

**Expected Response:** `200 OK` with the payment method object.

### Verify: Delete a Payment Method

```bash
curl -s -X DELETE https://YOUR_API_URL/api/v1/merchants/MERCHANT_ID/customers/CUSTOMER_ID/payment_methods/PAYMENT_METHOD_ID \
  -H "Accept: application/json" \
  -H "Authorization: Bearer YOUR_API_KEY" | jq
```

**Expected Response:** `204 No Content`

After deletion, verify it's gone by listing payment methods again - the deleted one should no longer appear.

---

## Step 6: Create a Transaction

Transactions can be created in two ways:
1. **Using a token** - Reference a saved payment method by its ID
2. **Inline payment method** - Provide bank details directly (one-time use, not saved)

> **Important:** Transaction amounts are in **cents**. For example, `1000` = $10.00.

### Option A: Transaction with Inline Payment Method

This creates a one-time transaction without saving the payment method.

```bash
curl -s -X POST https://YOUR_API_URL/api/v1/merchants/MERCHANT_ID/customers/CUSTOMER_ID/transactions \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer YOUR_API_KEY" \
  -d '{
    "amount": 1000,
    "transaction_type": "debit",
    "payment_method": {
      "payment_type": "ACH",
      "account_type": "checking",
      "account_number": "123456789",
      "routing_number": "021000021"
    }
  }' | jq
```

### Option B: Transaction with a Token

This uses a previously saved payment method.

```bash
curl -s -X POST https://YOUR_API_URL/api/v1/merchants/MERCHANT_ID/customers/CUSTOMER_ID/transactions \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer YOUR_API_KEY" \
  -d '{
    "amount": 1000,
    "transaction_type": "debit",
    "payment_method": {
      "id": "PAYMENT_METHOD_ID"
    }
  }' | jq
```

| Field | Description                                             |
|-------|---------------------------------------------------------|
| `amount` | Transaction amount in **cents** (e.g., `1000` = $10.00) |
| `transaction_type` | Type: `debit` or `credit`                               |
| `payment_method.id` | Token ID from a saved payment method (Option B)         |
| `payment_method.payment_type` | Payment type: `ACH` (Option A)                          |
| `payment_method.account_type` | Account type: `checking` or `savings` (Option A)        |
| `payment_method.account_number` | Bank account number (Option A)                          |
| `payment_method.routing_number` | Bank routing number (Option A)                          |

**Expected Response:**
- `202 Accepted` - Transaction is `Pending` and will be processed
- `201 Created` - Transaction is `Declined` or `Error` (no further processing)

```json
{
  "data": {
    "id": "01jfk7d1e5f6g7h8i9j0k1l2m3",
    "merchant_id": "01jfk3x7m9n2p4q5r6s7t8u9v0",
    "gateway_id": "01jfk4a8b2c3d4e5f6g7h8i9j0",
    "payment_method_id": "01jfk6c0d4e5f6g7h8i9j0k1l2",
    "amount": 1000,
    "transaction_type": "debit",
    "latest_transaction_state": {
      "state": "Pending",
      "message": "Pending processing",
      "date": "2025-12-16T12:00:00.000000Z"
    },
    "created_at": "2025-12-16T12:00:00.000000Z",
    "updated_at": "2025-12-16T12:00:00.000000Z"
  }
}
```

`Pending` transactions can later transition to `Settled`, `Failed`, or `Chargeback` as they process through Payliance.

### Verify: Inline Payment Methods Are NOT Saved

After creating a transaction with an inline payment method (Option A), list the customer's payment methods:

```bash
curl -s https://YOUR_API_URL/api/v1/merchants/MERCHANT_ID/customers/CUSTOMER_ID/payment_methods \
  -H "Accept: application/json" \
  -H "Authorization: Bearer YOUR_API_KEY" | jq
```

The inline payment method should **not** appear in the list - it was used for that transaction only.

### Verify: Deleted Tokens Cannot Be Used

Try to create a transaction using a deleted payment method token:

```bash
curl -s -X POST https://YOUR_API_URL/api/v1/merchants/MERCHANT_ID/customers/CUSTOMER_ID/transactions \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer YOUR_API_KEY" \
  -d '{
    "amount": 1000,
    "transaction_type": "debit",
    "payment_method": {
      "id": "DELETED_PAYMENT_METHOD_ID"
    }
  }' | jq
```

**Expected Response:** `404 Not Found` - deleted payment methods cannot be used.

### Verify: List Transactions for a Merchant

```bash
curl -s https://YOUR_API_URL/api/v1/merchants/MERCHANT_ID/transactions \
  -H "Accept: application/json" \
  -H "Authorization: Bearer YOUR_API_KEY" | jq
```

### Verify: View a Specific Transaction

```bash
curl -s https://YOUR_API_URL/api/v1/merchants/MERCHANT_ID/customers/CUSTOMER_ID/transactions/TRANSACTION_ID \
  -H "Accept: application/json" \
  -H "Authorization: Bearer YOUR_API_KEY" | jq
```

**Expected Response:** `200 OK` with the transaction object.

---

## Payliance Sandbox Testing

### Test Accounts

Payliance documents these test accounts for sandbox testing:

| Scenario | Account Number | Routing Number |
|----------|----------------|----------------|
| Success | `123456789` | `021000021` |
| Decline | `987654321` | `021000021` |

> **Note:** These accounts are documented by Payliance but may not work as expected in the sandbox environment. We are chasing Payliance for an update on working test credentials.
>
> **Workaround for declined transactions:** To test declined transactions, try using a very large amount (e.g., `999999999`).

### Payliance Sandbox Portal

You can view transaction status directly in the Payliance sandbox portal:

- **URL:** https://staging.portal.payliance.com/
- **Username:** `JDriftmier`
- **Password:** `PayliancePortal916$`

> **Note:** Access requires a Canada VPN connection.

---

## Creating a MerchantAdmin

A MerchantAdmin is a user who can only access merchants they are associated with. To create one, a SuperGlobalAdmin must:

1. Create a merchant (Step 2)
2. Create a user
3. Associate the user with the merchant

### Step 1: Create a User

```bash
curl -s -X POST https://YOUR_API_URL/api/v1/users \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer YOUR_SUPER_GLOBAL_ADMIN_API_KEY" | jq
```

**Expected Response:** `200 OK`

```json
{
  "data": {
    "id": "01jfk8e2f6g7h8i9j0k1l2m3n4",
    "role": "MerchantAdmin",
    "created_at": "2025-12-16T12:00:00.000000Z",
    "updated_at": "2025-12-16T12:00:00.000000Z",
    "api_key": "1|aBcDeFgHiJkLmNoPqRsTuVwXyZ..."
  }
}
```

Save the `id` and `api_key` - the API key is only shown once.

### Step 2: Associate the User with a Merchant

```bash
curl -s -X POST https://YOUR_API_URL/api/v1/merchants/users \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer YOUR_SUPER_GLOBAL_ADMIN_API_KEY" \
  -d '{
    "merchant_id": "MERCHANT_ID",
    "user_id": "USER_ID"
  }' | jq
```

**Expected Response:** `200 OK`

```json
{
  "data": {
    "user": {
      "id": "01jfk8e2f6g7h8i9j0k1l2m3n4",
      "role": "MerchantAdmin",
      "created_at": "2025-12-16T12:00:00.000000Z",
      "updated_at": "2025-12-16T12:00:00.000000Z"
    },
    "merchant": {
      "id": "01jfk3x7m9n2p4q5r6s7t8u9v0",
      "client_id": "APGM-0000001",
      "name": "Test Merchant",
      "state": "Active",
      "created_at": "2025-12-16T12:00:00.000000Z",
      "updated_at": "2025-12-16T12:00:00.000000Z"
    }
  }
}
```

The MerchantAdmin can now use their API key to access this merchant and its resources (customers, gateways, transactions, etc.). They cannot access other merchants.

---

## What's Next

This guide provides a walkthrough of the APGM API - it is **not** an exhaustive list of QA requirements.

QA should do their utmost to find:
- **Bugs** - Unexpected behaviour, incorrect responses, crashes
- **Vulnerabilities** - Security issues, data leaks, access control bypasses
- **Unintended features** - Behaviour that works but shouldn't

Testing should cover both **individual API calls** (edge cases, validation, error handling) and **complete workflows** (end-to-end scenarios, state transitions, data consistency).

### MerchantAdmins

This guide uses a SuperGlobalAdmin API key. The API also supports **MerchantAdmin** users, which are not covered here.

MerchantAdmins work like SuperGlobalAdmins, except they can only view, create, and update merchants and resources (customers, gateways, transactions, etc.) under merchants they are associated with. They cannot see or access other merchants' data.

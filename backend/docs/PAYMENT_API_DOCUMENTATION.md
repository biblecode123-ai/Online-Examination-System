# Payment API Documentation

## Overview

This document provides a comprehensive guide for frontend developers to integrate with the payment system. The system supports manual payment proof submission with admin approval workflow.

## Payment Workflow

```
1. User views available plans
   ↓
2. User selects a plan
   ↓
3. User views available payment accounts
   ↓
4. User submits payment proof (screenshot + details)
   ↓
5. Admin receives notification
   ↓
6. Admin approves/rejects payment
   ↓
7. User receives subscription (if approved)
```

## API Endpoints

### 1. Get Plans

**Endpoint:** `GET /plans`

**Description:** Retrieve all available subscription plans

**Authentication:** Not required

**Response:**
```json
{
  "plans": [
    {
      "id": 1,
      "name": "Monthly Premium",
      "price": "199.00",
      "duration_days": 30,
      "description": "Access all premium features for 30 days",
      "is_active": true
    },
    {
      "id": 2,
      "name": "Yearly Premium",
      "price": "1999.00",
      "duration_days": 365,
      "description": "Access all premium features for 365 days",
      "is_active": true
    }
  ]
}
```

---

### 2. Get Payment Accounts

**Endpoint:** `GET /payment-accounts`

**Description:** Retrieve all active payment accounts (bank accounts, mobile money, etc.)

**Authentication:** Not required

**Response:**
```json
{
  "accounts": [
    {
      "id": 1,
      "name": "CBE",
      "account_number": "1000180359064",
      "account_holder_name": "Kebede Guta",
      "bank_name": "Commercial Bank of Ethiopia",
      "account_type": "bank",
      "instructions": "Deposit at any CBE branch or use CBE mobile banking",
      "is_active": true,
      "sort_order": 1
    },
    {
      "id": 2,
      "name": "Telebirr",
      "account_number": "0905180028",
      "account_holder_name": "Millon Isme",
      "bank_name": "Ethio Telecom",
      "account_type": "telebirr",
      "instructions": "Pay using Telebirr app or USSD *994#",
      "is_active": true,
      "sort_order": 2
    }
  ]
}
```

---

### 3. Get Specific Payment Account

**Endpoint:** `GET /payment-accounts/{id}`

**Description:** Retrieve details of a specific payment account

**Authentication:** Not required

**Parameters:**
- `id` (path parameter) - Payment account ID

**Response:**
```json
{
  "account": {
    "id": 1,
    "name": "CBE",
    "account_number": "1000180359064",
    "account_holder_name": "Kebede Guta",
    "bank_name": "Commercial Bank of Ethiopia",
    "account_type": "bank",
    "instructions": "Deposit at any CBE branch or use CBE mobile banking",
    "is_active": true,
    "sort_order": 1
  }
}
```

---

### 4. Submit Payment Proof

**Endpoint:** `POST /payments/submit-proof`

**Description:** Submit payment proof with screenshot for admin review

**Authentication:** Required (Bearer token)

**Request Body (multipart/form-data):**
```
plan_id: integer (required)
amount: number (required, min: 0)
transaction_id: string (optional, auto-generated if not provided)
payment_method: string (optional, defaults to "Manual" if not provided)
screenshot: file (required, image: jpg/jpeg/png, max: 4MB)
notes: string (optional)
```

**Example Request:**
```javascript
const formData = new FormData();
formData.append('plan_id', 1);
formData.append('amount', '199.00');
formData.append('transaction_id', 'TXN123456789');
formData.append('payment_method', 'CBE');
formData.append('screenshot', fileObject);
formData.append('notes', 'Payment made via CBE mobile banking');

const response = await fetch('/api/payments/submit-proof', {
  method: 'POST',
  headers: {
    'Authorization': `Bearer ${token}`,
  },
  body: formData
});
```

**Success Response (201):**
```json
{
  "success": true,
  "message": "Payment proof submitted successfully and is pending review.",
  "payment": {
    "id": 1,
    "user_id": 5,
    "plan_id": 1,
    "amount": "199.00",
    "transaction_id": "TXN123456789",
    "payment_method": "CBE",
    "screenshot": "payments/proofs/abc123.jpg",
    "notes": "Payment made via CBE mobile banking",
    "status": "pending",
    "created_at": "2026-05-31T08:30:00.000000Z"
  }
}
```

**Error Response (422):**
```json
{
  "errors": {
    "screenshot": ["The screenshot must be an image."],
    "transaction_id": ["The transaction id has already been taken."]
  }
}
```

**Note:** If `transaction_id` is not provided, the backend will auto-generate one in the format `MANUAL-{user_id}-{timestamp}`. If `payment_method` is not provided, it defaults to "Manual". These fields are optional and only needed if you want to track specific transaction IDs or payment methods.

---

### 5. Get My Payments

**Endpoint:** `GET /payments/my`

**Description:** Retrieve current user's payment history

**Authentication:** Required (Bearer token)

**Response:**
```json
{
  "payments": {
    "data": [
      {
        "id": 1,
        "user_id": 5,
        "plan_id": 1,
        "amount": "199.00",
        "transaction_id": "TXN123456789",
        "payment_method": "CBE",
        "screenshot": "payments/proofs/abc123.jpg",
        "status": "approved",
        "admin_id": 1,
        "created_at": "2026-05-31T08:30:00.000000Z",
        "plan": {
          "id": 1,
          "name": "Monthly Premium",
          "price": "199.00",
          "duration_days": 30
        }
      }
    ],
    "current_page": 1,
    "per_page": 10,
    "total": 1
  }
}
```

---

### 6. Initiate Payment

**Endpoint:** `POST /payments/initiate`

**Description:** Create a pending payment record (alternative to submit-proof)

**Authentication:** Required (Bearer token)

**Request Body (JSON):**
```json
{
  "plan_id": 1
}
```

**Success Response (201):**
```json
{
  "message": "Payment initiated successfully",
  "payment": {
    "id": 1,
    "user_id": 5,
    "plan_id": 1,
    "amount": "199.00",
    "status": "pending"
  },
  "plan": {
    "id": 1,
    "name": "Monthly Premium",
    "price": "199.00",
    "duration_days": 30
  }
}
```

---

## Payment Status Values

- `pending` - Payment submitted, awaiting admin review
- `approved` - Payment approved by admin, subscription activated
- `rejected` - Payment rejected by admin

---

## Frontend Implementation Guide

### Step 1: Display Plans

```javascript
// Fetch and display plans
async function loadPlans() {
  const response = await fetch('/api/plans');
  const data = await response.json();
  
  data.plans.forEach(plan => {
    // Render plan card
    renderPlanCard(plan);
  });
}
```

### Step 2: Display Payment Accounts

```javascript
// Fetch and display payment accounts
async function loadPaymentAccounts() {
  const response = await fetch('/api/payment-accounts');
  const data = await response.json();
  
  data.accounts.forEach(account => {
    // Render payment account option
    renderPaymentAccount(account);
  });
}
```

### Step 3: Submit Payment Proof

```javascript
async function submitPaymentProof(formData) {
  const token = localStorage.getItem('auth_token');
  
  const response = await fetch('/api/payments/submit-proof', {
    method: 'POST',
    headers: {
      'Authorization': `Bearer ${token}`,
    },
    body: formData
  });
  
  if (response.ok) {
    const data = await response.json();
    alert(data.message);
    // Redirect to payment history
  } else {
    const error = await response.json();
    alert('Error: ' + Object.values(error.errors).join(', '));
  }
}
```

### Step 4: Check Payment Status

```javascript
async function checkPaymentStatus() {
  const token = localStorage.getItem('auth_token');
  
  const response = await fetch('/api/payments/my', {
    headers: {
      'Authorization': `Bearer ${token}`,
    }
  });
  
  const data = await response.json();
  
  // Display payment status to user
  data.payments.data.forEach(payment => {
    renderPaymentStatus(payment);
  });
}
```

---

## Error Handling

### Common Errors

**401 Unauthorized**
- Cause: Missing or invalid authentication token
- Solution: Redirect user to login page

**422 Validation Error**
- Cause: Invalid request data
- Solution: Display validation errors to user

**404 Not Found**
- Cause: Resource not found (invalid plan_id or account_id)
- Solution: Verify IDs are correct

**500 Server Error**
- Cause: Server-side error
- Solution: Display generic error message and contact support

---

## Best Practices

1. **Always validate user input** before submitting to API
2. **Display payment instructions** clearly to users
3. **Show payment status** updates to users
4. **Handle file uploads** with progress indicators
5. **Store authentication token securely**
6. **Implement retry logic** for failed requests
7. **Display helpful error messages** to users

---

## Testing Checklist

- [ ] Can view all available plans
- [ ] Can view all payment accounts
- [ ] Can select a plan
- [ ] Can select a payment account
- [ ] Can upload payment screenshot
- [ ] Can submit payment proof
- [ ] Can view payment history
- [ ] Can see payment status updates
- [ ] Error handling works correctly
- [ ] Authentication works correctly

---

## Support

For any issues or questions regarding the payment API, contact the backend development team.

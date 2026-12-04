<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Confirmation</title>
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            line-height: 1.6;
            color: #333;
            max-width: 600px;
            margin: 0 auto;
            padding: 20px;
        }
        .header {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            color: white;
            padding: 30px;
            text-align: center;
            border-radius: 10px 10px 0 0;
        }
        .content {
            background: #f9f9f9;
            padding: 30px;
            border-radius: 0 0 10px 10px;
        }
        .details {
            background: white;
            padding: 20px;
            border-radius: 5px;
            margin: 20px 0;
            border: 1px solid #ddd;
        }
        .detail-row {
            display: flex;
            justify-content: space-between;
            padding: 10px 0;
            border-bottom: 1px solid #eee;
        }
        .detail-row:last-child {
            border-bottom: none;
        }
        .label {
            font-weight: bold;
            color: #666;
        }
        .value {
            color: #333;
        }
        .footer {
            text-align: center;
            margin-top: 20px;
            color: #666;
            font-size: 12px;
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>Payment Confirmed! ✅</h1>
    </div>
    
    <div class="content">
        <h2>Hello {{ $user->name ?? $user->username }},</h2>
        
        <p>Thank you for your payment! We're happy to confirm that your payment has been processed successfully.</p>
        
        <div class="details">
            <div class="detail-row">
                <span class="label">Transaction ID:</span>
                <span class="value">{{ $transactionId }}</span>
            </div>
            <div class="detail-row">
                <span class="label">Amount:</span>
                <span class="value">{{ $currency }} {{ $amount }}</span>
            </div>
            <div class="detail-row">
                <span class="label">Date:</span>
                <span class="value">{{ $payment->created_at->format('F j, Y, g:i A') }}</span>
            </div>
            <div class="detail-row">
                <span class="label">Status:</span>
                <span class="value" style="color: #28a745; font-weight: bold;">Completed</span>
            </div>
        </div>
        
        <p>Your transaction has been recorded and you now have access to all premium features.</p>
        
        <p>If you have any questions about your payment, please contact our support team.</p>
        
        <p>Best regards,<br>The Ofijan Team</p>
    </div>
    
    <div class="footer">
        <p>&copy; {{ date('Y') }} Ofijan. All rights reserved.</p>
        <p>This email was sent to {{ $user->email }}</p>
    </div>
</body>
</html>

<?php

namespace App\Http\Controllers\Api\V1\Affiliate;

/**
 * @OA\Info(
 *     title="Ofijan Affiliate Marketing API",
 *     version="1.0.0",
 *     description="Affiliate Marketing & Referral System API for Ofijan Platform.
 *
 * This API manages:
 * - **Promoters** — CRUD, lifecycle (apply → approve/reject → activate/suspend)
 * - **Referral Links** — Campaign & UTM tracking
 * - **Click Tracking** — Public endpoint for tracking referral link clicks
 * - **Commissions** — Ad revenue, premium, bonus with pending→approved→paid lifecycle
 * - **Wallets** — Balance tracking (pending, approved, paid, withdrawable)
 * - **Withdrawals** — Request, approve, reject, mark paid
 * - **Fraud Detection** — Scanning, evaluation, resolution
 * - **Settings** — RPM, commission rates, holding days (all configurable)
 * - **Analytics** — Admin dashboards, promoter performance reports
 *
 * ## Authentication
 * Use Bearer token authentication via Laravel Sanctum.
 * Include the token in the `Authorization: Bearer <token>` header.
 *
 * ## Rate Limiting
 * - Public endpoints: 30 requests per minute
 * - Authenticated endpoints: 60 requests per minute
 * - Admin endpoints: 120 requests per minute
 * - Affiliate click tracking: 300 requests per minute",
 *     @OA\Contact(
 *         email="support@ofijan.com",
 *         name="Ofijan Support"
 *     ),
 *     @OA\License(
 *         name="Proprietary",
 *         url="https://ofijan.com/terms"
 *     )
 * )
 *
 * @OA\Server(
 *     url="/api/v1",
 *     description="API V1 Server"
 * )
 *
 * @OA\Server(
 *     url="http://localhost:8000/api/v1",
 *     description="Local Development Server"
 * )
 *
 * @OA\SecurityScheme(
 *     type="http",
 *     scheme="bearer",
 *     securityScheme="sanctum",
 *     description="Enter your Sanctum Bearer Token. Example: Bearer 1|abc123def456..."
 * )
 *
 * ============================================================
 * BASE RESPONSE SCHEMAS
 * ============================================================
 *
 * @OA\Schema(
 *     schema="SuccessResponse",
 *     description="Standard success response wrapper",
 *     @OA\Property(property="success", type="boolean", example=true),
 *     @OA\Property(property="message", type="string", example="Operation completed successfully"),
 *     @OA\Property(property="data", type="object", nullable=true)
 * )
 *
 * @OA\Schema(
 *     schema="PaginatedMeta",
 *     description="Pagination metadata",
 *     @OA\Property(property="current_page", type="integer", example=1),
 *     @OA\Property(property="last_page", type="integer", example=5),
 *     @OA\Property(property="per_page", type="integer", example=15),
 *     @OA\Property(property="total", type="integer", example=73),
 *     @OA\Property(property="from", type="integer", example=1, nullable=true),
 *     @OA\Property(property="to", type="integer", example=15, nullable=true),
 *     @OA\Property(property="path", type="string", example="http://localhost/api/v1/admin/affiliate/promoters"),
 *     @OA\Property(
 *         property="links",
 *         type="object",
 *         @OA\Property(property="first", type="string", example="http://localhost/api/v1/admin/affiliate/promoters?page=1"),
 *         @OA\Property(property="last", type="string", example="http://localhost/api/v1/admin/affiliate/promoters?page=5"),
 *         @OA\Property(property="prev", type="string", nullable=true, example="http://localhost/api/v1/admin/affiliate/promoters?page=2"),
 *         @OA\Property(property="next", type="string", nullable=true, example="http://localhost/api/v1/admin/affiliate/promoters?page=4")
 *     )
 * )
 *
 * @OA\Schema(
 *     schema="PaginatedResponse",
 *     description="Standard paginated response with data array and meta",
 *     allOf={
 *         @OA\Schema(ref="#/components/schemas/SuccessResponse"),
 *         @OA\Schema(
 *             @OA\Property(property="data", type="array", @OA\Items(type="object")),
 *             @OA\Property(property="meta", ref="#/components/schemas/PaginatedMeta")
 *         )
 *     }
 * )
 *
 * @OA\Schema(
 *     schema="ErrorResponse",
 *     description="Validation or error response",
 *     @OA\Property(property="success", type="boolean", example=false),
 *     @OA\Property(property="message", type="string", example="Validation failed"),
 *     @OA\Property(
 *         property="errors",
 *         type="object",
 *         example={"email": {"The email field is required."}, "password": {"The password must be at least 8 characters."}},
 *         @OA\AdditionalProperties(type="array", @OA\Items(type="string"))
 *     )
 * )
 *
 * @OA\Schema(
 *     schema="UnauthorizedResponse",
 *     description="401 Unauthorized response",
 *     @OA\Property(property="message", type="string", example="Unauthenticated. Please login to access this resource.")
 * )
 *
 * @OA\Schema(
 *     schema="ForbiddenResponse",
 *     description="403 Forbidden response",
 *     @OA\Property(property="message", type="string", example="Unauthorized. You do not have permission to access this resource."),
 *     @OA\Property(property="required_role", type="string", example="admin"),
 *     @OA\Property(property="your_role", type="string", example="student")
 * )
 *
 * @OA\Schema(
 *     schema="NotFoundResponse",
 *     description="404 Not Found response",
 *     @OA\Property(property="message", type="string", example="Resource not found"),
 *     @OA\Property(property="success", type="boolean", example=false)
 * )
 *
 * ============================================================
 * AFFILIATE SCHEMAS
 * ============================================================
 *
 * @OA\Schema(
 *     schema="Promoter",
 *     description="Affiliate promoter with user and wallet details",
 *     @OA\Property(property="id", type="string", format="uuid", example="550e8400-e29b-41d4-a716-446655440000"),
 *     @OA\Property(property="user_id", type="integer", example=42),
 *     @OA\Property(property="promoter_code", type="string", example="OFJ-A1B2-345"),
 *     @OA\Property(property="status", type="string", enum={"pending", "active", "suspended", "rejected"}, example="active"),
 *     @OA\Property(property="payment_email", type="string", format="email", nullable=true, example="promoter@example.com"),
 *     @OA\Property(property="payment_phone", type="string", nullable=true, example="+251911223344"),
 *     @OA\Property(property="payment_method", type="string", enum={"bank", "cbe", "telebirr", "manual"}, nullable=true, example="telebirr"),
 *     @OA\Property(property="notes", type="string", nullable=true, example="Preferred payment via Telebirr"),
 *     @OA\Property(property="approved_at", type="string", format="date-time", nullable=true, example="2026-07-20T14:30:00Z"),
 *     @OA\Property(property="suspended_at", type="string", format="date-time", nullable=true, example=null),
 *     @OA\Property(property="created_at", type="string", format="date-time", example="2026-07-15T10:00:00Z"),
 *     @OA\Property(property="updated_at", type="string", format="date-time", example="2026-07-20T14:30:00Z"),
 *     @OA\Property(
 *         property="user",
 *         type="object",
 *         nullable=true,
 *         @OA\Property(property="id", type="integer", example=42),
 *         @OA\Property(property="name", type="string", example="Abebe Kebede"),
 *         @OA\Property(property="email", type="string", format="email", example="abebe@example.com"),
 *         @OA\Property(property="role", type="string", example="promoter")
 *     ),
 *     @OA\Property(
 *         property="wallet",
 *         type="object",
 *         nullable=true,
 *         ref="#/components/schemas/Wallet"
 *     ),
 *     @OA\Property(
 *         property="approver",
 *         type="object",
 *         nullable=true,
 *         @OA\Property(property="id", type="integer", example=1),
 *         @OA\Property(property="name", type="string", example="Admin User")
 *     )
 * )
 *
 * @OA\Schema(
 *     schema="PromoterProfile",
 *     description="Extended promoter profile with wallet and computed stats",
 *     allOf={
 *         @OA\Schema(ref="#/components/schemas/Promoter"),
 *         @OA\Schema(
 *             @OA\Property(property="total_referrals", type="integer", example=24),
 *             @OA\Property(property="total_commission_earned", type="number", format="float", example=1250.50)
 *         )
 *     }
 * )
 *
 * @OA\Schema(
 *     schema="ApplicationStatusResponse",
 *     description="Promoter application status check response",
 *     @OA\Property(property="status", type="string", enum={"not_applied", "pending", "active", "suspended", "rejected"}, example="pending"),
 *     @OA\Property(property="can_apply", type="boolean", example=false),
 *     @OA\Property(property="promoter", type="object", nullable=true, ref="#/components/schemas/PromoterProfile"),
 *     @OA\Property(property="message", type="string", example="Your application is being reviewed by the admin team.")
 * )
 *
 * @OA\Schema(
 *     schema="PromoterApplyRequest",
 *     description="Request body for submitting a promoter application",
 *     @OA\Property(property="payment_email", type="string", format="email", example="promoter@example.com"),
 *     @OA\Property(property="payment_phone", type="string", example="+251911223344"),
 *     @OA\Property(property="payment_method", type="string", enum={"bank", "cbe", "telebirr", "manual"}, example="telebirr"),
 *     @OA\Property(
 *         property="payment_details",
 *         type="object",
 *         description="Payment account details",
 *         @OA\Property(property="account_name", type="string", example="Abebe Kebede"),
 *         @OA\Property(property="account_number", type="string", example="1000123456789"),
 *         @OA\Property(property="bank_name", type="string", example="Commercial Bank of Ethiopia")
 *     ),
 *     @OA\Property(property="notes", type="string", maxLength=500, example="I have a large social media following and can refer many students.")
 * )
 *
 * @OA\Schema(
 *     schema="PromoterAdminCreateRequest",
 *     description="Request body for admin to create a promoter directly",
 *     required={"user_id"},
 *     @OA\Property(property="user_id", type="integer", example=42, description="The user ID to promote"),
 *     @OA\Property(property="status", type="string", enum={"pending", "active", "suspended"}, example="active"),
 *     @OA\Property(property="payment_email", type="string", format="email", example="promoter@example.com"),
 *     @OA\Property(property="payment_phone", type="string", example="+251911223344"),
 *     @OA\Property(property="payment_method", type="string", enum={"bank", "cbe", "telebirr", "manual"}, example="bank"),
 *     @OA\Property(property="notes", type="string", maxLength=1000, example="High-potential promoter from social media campaign")
 * )
 *
 * @OA\Schema(
 *     schema="PromoterUpdateRequest",
 *     description="Request body for updating a promoter",
 *     @OA\Property(property="payment_email", type="string", format="email", example="newemail@example.com"),
 *     @OA\Property(property="payment_phone", type="string", example="+251987654321"),
 *     @OA\Property(property="payment_method", type="string", enum={"bank", "cbe", "telebirr", "manual"}, example="cbe"),
 *     @OA\Property(property="payment_details", type="object"),
 *     @OA\Property(property="notes", type="string", example="Updated payment information")
 * )
 *
 * @OA\Schema(
 *     schema="ReferralLink",
 *     description="A unique referral link owned by a promoter",
 *     @OA\Property(property="id", type="string", format="uuid", example="660e8400-e29b-41d4-a716-446655440001"),
 *     @OA\Property(property="promoter_id", type="string", format="uuid", example="550e8400-e29b-41d4-a716-446655440000"),
 *     @OA\Property(property="code", type="string", example="SUMMER26"),
 *     @OA\Property(property="url", type="string", format="url", example="https://www.ofijan.com/register?ref=OFJ-A1B2-345&campaign=summer26"),
 *     @OA\Property(property="campaign", type="string", nullable=true, example="summer2026"),
 *     @OA\Property(property="utm_source", type="string", nullable=true, example="facebook"),
 *     @OA\Property(property="utm_medium", type="string", nullable=true, example="social"),
 *     @OA\Property(property="utm_campaign", type="string", nullable=true, example="summer_promo"),
 *     @OA\Property(property="utm_term", type="string", nullable=true, example="education"),
 *     @OA\Property(property="utm_content", type="string", nullable=true, example="banner_ad_1"),
 *     @OA\Property(property="click_count", type="integer", example=142),
 *     @OA\Property(property="is_active", type="boolean", example=true),
 *     @OA\Property(property="created_at", type="string", format="date-time", example="2026-07-15T10:00:00Z"),
 *     @OA\Property(property="updated_at", type="string", format="date-time", example="2026-07-22T08:30:00Z")
 * )
 *
 * @OA\Schema(
 *     schema="ReferralLinkCreateRequest",
 *     description="Request body for creating a new referral link",
 *     @OA\Property(property="campaign", type="string", maxLength=255, example="summer2026"),
 *     @OA\Property(property="utm_source", type="string", maxLength=255, example="facebook"),
 *     @OA\Property(property="utm_medium", type="string", maxLength=255, example="social"),
 *     @OA\Property(property="utm_campaign", type="string", maxLength=255, example="summer_promo"),
 *     @OA\Property(property="utm_term", type="string", maxLength=255, example="education"),
 *     @OA\Property(property="utm_content", type="string", maxLength=255, example="banner_ad_1")
 * )
 *
 * @OA\Schema(
 *     schema="AffiliateClick",
 *     description="Record of a referral link click",
 *     @OA\Property(property="id", type="string", format="uuid", example="770e8400-e29b-41d4-a716-446655440002"),
 *     @OA\Property(property="promoter_id", type="string", format="uuid", example="550e8400-e29b-41d4-a716-446655440000"),
 *     @OA\Property(property="referral_link_id", type="string", format="uuid", nullable=true, example="660e8400-e29b-41d4-a716-446655440001"),
 *     @OA\Property(property="visitor_id", type="string", example="a1b2c3d4e5f6..."),
 *     @OA\Property(property="ip_address", type="string", example="192.168.1.100"),
 *     @OA\Property(property="user_agent", type="string", nullable=true, example="Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/120.0"),
 *     @OA\Property(property="referrer_url", type="string", nullable=true, example="https://facebook.com/some-post"),
 *     @OA\Property(property="landing_page", type="string", nullable=true, example="/register"),
 *     @OA\Property(property="country", type="string", nullable=true, example="Ethiopia"),
 *     @OA\Property(property="device_type", type="string", nullable=true, enum={"mobile", "tablet", "desktop"}, example="mobile"),
 *     @OA\Property(property="browser", type="string", nullable=true, example="Chrome"),
 *     @OA\Property(property="platform", type="string", nullable=true, example="Android"),
 *     @OA\Property(property="is_unique", type="boolean", example=true),
 *     @OA\Property(property="clicked_at", type="string", format="date-time", example="2026-07-22T14:30:00Z"),
 *     @OA\Property(property="created_at", type="string", format="date-time", example="2026-07-22T14:30:00Z")
 * )
 *
 * @OA\Schema(
 *     schema="TrackClickRequest",
 *     description="Request body for tracking a referral link click",
 *     required={"code"},
 *     @OA\Property(property="code", type="string", example="SUMMER26", description="The referral code from the link"),
 *     @OA\Property(property="ip_address", type="string", example="192.168.1.100"),
 *     @OA\Property(property="user_agent", type="string", example="Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/120.0"),
 *     @OA\Property(property="referrer_url", type="string", example="https://facebook.com/some-post"),
 *     @OA\Property(property="landing_page", type="string", example="/register"),
 *     @OA\Property(property="device_type", type="string", enum={"mobile", "tablet", "desktop"}, example="mobile"),
 *     @OA\Property(property="browser", type="string", example="Chrome"),
 *     @OA\Property(property="platform", type="string", example="Android"),
 *     @OA\Property(property="country", type="string", example="Ethiopia"),
 *     @OA\Property(property="session_id", type="string", example="abc123session456")
 * )
 *
 * @OA\Schema(
 *     schema="TrackClickResponse",
 *     description="Response after tracking a referral click",
 *     @OA\Property(property="click_id", type="string", format="uuid", example="770e8400-e29b-41d4-a716-446655440002"),
 *     @OA\Property(property="promoter_id", type="string", format="uuid", example="550e8400-e29b-41d4-a716-446655440000"),
 *     @OA\Property(property="redirect_url", type="string", format="url", example="https://www.ofijan.com/register")
 * )
 *
 * @OA\Schema(
 *     schema="Commission",
 *     description="A commission earned by a promoter",
 *     @OA\Property(property="id", type="string", format="uuid", example="880e8400-e29b-41d4-a716-446655440003"),
 *     @OA\Property(property="promoter_id", type="string", format="uuid", example="550e8400-e29b-41d4-a716-446655440000"),
 *     @OA\Property(property="type", type="string", enum={"ad", "premium", "bonus", "adjustment"}, example="ad"),
 *     @OA\Property(property="source_id", type="string", nullable=true, example="990e8400-e29b-41d4-a716-446655440004"),
 *     @OA\Property(property="amount", type="number", format="float", example=1.25),
 *     @OA\Property(property="commission_rate", type="number", format="float", example=50.0),
 *     @OA\Property(property="currency", type="string", example="ETB"),
 *     @OA\Property(property="status", type="string", enum={"pending", "approved", "rejected", "paid"}, example="pending"),
 *     @OA\Property(property="description", type="string", nullable=true, example="Ad revenue commission for 2026-07-21"),
 *     @OA\Property(property="admin_notes", type="string", nullable=true, example="Approved after verification"),
 *     @OA\Property(property="transaction_reference", type="string", nullable=true, example="TXN-AD-20260722-001"),
 *     @OA\Property(property="approved_by", type="integer", nullable=true, example=1),
 *     @OA\Property(property="approved_at", type="string", format="date-time", nullable=true, example="2026-07-22T10:00:00Z"),
 *     @OA\Property(property="paid_at", type="string", format="date-time", nullable=true, example="2026-07-23T14:00:00Z"),
 *     @OA\Property(property="created_at", type="string", format="date-time", example="2026-07-22T08:00:00Z"),
 *     @OA\Property(property="updated_at", type="string", format="date-time", example="2026-07-22T10:00:00Z"),
 *     @OA\Property(
 *         property="promoter",
 *         type="object",
 *         nullable=true,
 *         @OA\Property(property="id", type="string", format="uuid"),
 *         @OA\Property(property="promoter_code", type="string")
 *     )
 * )
 *
 * @OA\Schema(
 *     schema="BonusCommissionRequest",
 *     description="Request body for creating a bonus commission",
 *     required={"promoter_id", "amount", "description"},
 *     @OA\Property(property="promoter_id", type="string", format="uuid", example="550e8400-e29b-41d4-a716-446655440000"),
 *     @OA\Property(property="amount", type="number", format="float", minimum=0.01, example=500.00),
 *     @OA\Property(property="description", type="string", maxLength=500, example="Q3 2026 Performance Bonus")
 * )
 *
 * @OA\Schema(
 *     schema="Wallet",
 *     description="Promoter's wallet with all balance types",
 *     @OA\Property(property="id", type="string", format="uuid", example="aa0e8400-e29b-41d4-a716-446655440005"),
 *     @OA\Property(property="promoter_id", type="string", format="uuid", example="550e8400-e29b-41d4-a716-446655440000"),
 *     @OA\Property(property="pending_balance", type="number", format="float", example=150.75),
 *     @OA\Property(property="approved_balance", type="number", format="float", example=320.50),
 *     @OA\Property(property="paid_balance", type="number", format="float", example=1200.00),
 *     @OA\Property(property="withdrawable_balance", type="number", format="float", example=280.50),
 *     @OA\Property(property="lifetime_earnings", type="number", format="float", example=3450.25),
 *     @OA\Property(property="lifetime_paid", type="number", format="float", example=1200.00),
 *     @OA\Property(property="last_calculated_at", type="string", format="date-time", nullable=true, example="2026-07-25T02:00:00Z"),
 *     @OA\Property(property="created_at", type="string", format="date-time", example="2026-07-15T10:00:00Z"),
 *     @OA\Property(property="updated_at", type="string", format="date-time", example="2026-07-25T02:00:00Z")
 * )
 *
 * @OA\Schema(
 *     schema="Withdrawal",
 *     description="A withdrawal request from a promoter",
 *     @OA\Property(property="id", type="string", format="uuid", example="bb0e8400-e29b-41d4-a716-446655440006"),
 *     @OA\Property(property="promoter_id", type="string", format="uuid", example="550e8400-e29b-41d4-a716-446655440000"),
 *     @OA\Property(property="transaction_reference", type="string", example="WTH-A1B2-1721829600"),
 *     @OA\Property(property="amount", type="number", format="float", example=500.00),
 *     @OA\Property(property="fee", type="number", format="float", example=5.00),
 *     @OA\Property(property="net_amount", type="number", format="float", example=495.00),
 *     @OA\Property(property="payment_method", type="string", enum={"bank", "cbe", "telebirr", "manual"}, example="telebirr"),
 *     @OA\Property(property="payment_phone", type="string", nullable=true, example="+251911223344"),
 *     @OA\Property(property="payment_details", type="object", nullable=true),
 *     @OA\Property(property="status", type="string", enum={"pending", "approved", "rejected", "paid"}, example="pending"),
 *     @OA\Property(property="notes", type="string", nullable=true, example="First withdrawal"),
 *     @OA\Property(property="admin_notes", type="string", nullable=true, example="Processed via Telebirr"),
 *     @OA\Property(property="approved_by", type="integer", nullable=true, example=1),
 *     @OA\Property(property="approved_at", type="string", format="date-time", nullable=true),
 *     @OA\Property(property="paid_at", type="string", format="date-time", nullable=true),
 *     @OA\Property(property="rejected_at", type="string", format="date-time", nullable=true),
 *     @OA\Property(property="created_at", type="string", format="date-time", example="2026-07-24T16:00:00Z"),
 *     @OA\Property(property="updated_at", type="string", format="date-time", example="2026-07-24T16:00:00Z"),
 *     @OA\Property(
 *         property="promoter",
 *         type="object",
 *         nullable=true,
 *         @OA\Property(property="id", type="string", format="uuid"),
 *         @OA\Property(property="promoter_code", type="string"),
 *         @OA\Property(property="user", type="object",
 *             @OA\Property(property="name", type="string"),
 *             @OA\Property(property="email", type="string")
 *         )
 *     )
 * )
 *
 * @OA\Schema(
 *     schema="WithdrawalRequest",
 *     description="Request body for requesting a withdrawal",
 *     required={"amount", "payment_method"},
 *     @OA\Property(property="amount", type="number", format="float", minimum=100, example=500.00, description="Must be >= minimum withdrawal amount"),
 *     @OA\Property(property="payment_method", type="string", enum={"bank", "cbe", "telebirr", "manual"}, example="telebirr"),
 *     @OA\Property(property="payment_phone", type="string", example="+251911223344"),
 *     @OA\Property(property="payment_details", type="object"),
 *     @OA\Property(property="notes", type="string", example="First withdrawal request")
 * )
 *
 * @OA\Schema(
 *     schema="FraudLog",
 *     description="A fraud detection log entry",
 *     @OA\Property(property="id", type="string", format="uuid", example="cc0e8400-e29b-41d4-a716-446655440007"),
 *     @OA\Property(property="promoter_id", type="string", format="uuid", nullable=true, example="550e8400-e29b-41d4-a716-446655440000"),
 *     @OA\Property(property="user_id", type="integer", nullable=true, example=42),
 *     @OA\Property(property="type", type="string", enum={"duplicate_ip", "vpn", "disposable_email", "self_referral", "multiple_accounts", "rapid_registration"}, example="self_referral"),
 *     @OA\Property(property="severity", type="string", enum={"low", "medium", "high", "critical"}, example="critical"),
 *     @OA\Property(property="description", type="string", example="User is referring themselves - promoter_user_id matches attributed user"),
 *     @OA\Property(property="evidence", type="object", nullable=true),
 *     @OA\Property(property="risk_score", type="number", format="float", example=100),
 *     @OA\Property(property="status", type="string", enum={"open", "resolved", "false_positive"}, example="open"),
 *     @OA\Property(property="resolution_notes", type="string", nullable=true, example="Reviewed - confirmed false positive"),
 *     @OA\Property(property="resolved_by", type="integer", nullable=true, example=1),
 *     @OA\Property(property="resolved_at", type="string", format="date-time", nullable=true),
 *     @OA\Property(property="created_at", type="string", format="date-time", example="2026-07-22T08:00:00Z"),
 *     @OA\Property(
 *         property="promoter",
 *         type="object",
 *         nullable=true,
 *         @OA\Property(property="id", type="string", format="uuid"),
 *         @OA\Property(property="promoter_code", type="string"),
 *         @OA\Property(property="user", type="object",
 *             @OA\Property(property="name", type="string"),
 *             @OA\Property(property="email", type="string")
 *         )
 *     )
 * )
 *
 * @OA\Schema(
 *     schema="FraudResolveRequest",
 *     description="Request body for resolving a fraud log",
 *     required={"resolution_notes", "status"},
 *     @OA\Property(property="resolution_notes", type="string", example="Reviewed IP logs - confirmed legitimate traffic"),
 *     @OA\Property(property="status", type="string", enum={"resolved", "false_positive"}, example="false_positive")
 * )
 *
 * @OA\Schema(
 *     schema="Attribution",
 *     description="A user-to-promoter attribution record",
 *     @OA\Property(property="id", type="string", format="uuid"),
 *     @OA\Property(property="promoter_id", type="string", format="uuid"),
 *     @OA\Property(property="user_id", type="integer"),
 *     @OA\Property(property="referral_link_id", type="string", format="uuid", nullable=true),
 *     @OA\Property(property="attribution_model", type="string", enum={"first_click", "last_click"}, example="first_click"),
 *     @OA\Property(property="attributed_at", type="string", format="date-time"),
 *     @OA\Property(property="created_at", type="string", format="date-time"),
 *     @OA\Property(
 *         property="user",
 *         type="object",
 *         @OA\Property(property="id", type="integer"),
 *         @OA\Property(property="name", type="string"),
 *         @OA\Property(property="email", type="string")
 *     ),
 *     @OA\Property(
 *         property="promoter",
 *         type="object",
 *         @OA\Property(property="id", type="string", format="uuid"),
 *         @OA\Property(property="promoter_code", type="string"),
 *         @OA\Property(property="user", type="object",
 *             @OA\Property(property="name", type="string"),
 *             @OA\Property(property="email", type="string")
 *         )
 *     )
 * )
 *
 * @OA\Schema(
 *     schema="Setting",
 *     description="An affiliate system setting",
 *     @OA\Property(property="id", type="string", format="uuid", example="dd0e8400-e29b-41d4-a716-446655440008"),
 *     @OA\Property(property="key", type="string", example="rpm"),
 *     @OA\Property(property="value", type="string", example="2.50"),
 *     @OA\Property(property="type", type="string", enum={"string", "integer", "float", "boolean", "json"}, example="float"),
 *     @OA\Property(property="description", type="string", nullable=true, example="Revenue Per Mille - earnings per 1000 page views"),
 *     @OA\Property(property="is_active", type="boolean", example=true),
 *     @OA\Property(property="created_at", type="string", format="date-time"),
 *     @OA\Property(property="updated_at", type="string", format="date-time")
 * )
 *
 * @OA\Schema(
 *     schema="SettingUpdateRequest",
 *     description="Request body for updating a setting",
 *     required={"value"},
 *     @OA\Property(property="value", type="string", example="3.00"),
 *     @OA\Property(property="type", type="string", enum={"string", "integer", "float", "boolean", "json"}, example="float")
 * )
 *
 * @OA\Schema(
 *     schema="AdminAnalyticsResponse",
 *     description="Admin analytics overview response",
 *     @OA\Property(property="total_promoters", type="integer", example=24),
 *     @OA\Property(property="active_promoters", type="integer", example=18),
 *     @OA\Property(property="pending_applications", type="integer", example=3),
 *     @OA\Property(property="total_earnings", type="number", format="float", example=12500.50),
 *     @OA\Property(property="total_paid", type="number", format="float", example=8500.00),
 *     @OA\Property(property="total_referrals", type="integer", example=342),
 *     @OA\Property(property="total_clicks", type="integer", example=5871),
 *     @OA\Property(property="open_fraud_cases", type="integer", example=2),
 *     @OA\Property(property="monthly_growth", type="object",
 *         @OA\Property(property="promoters", type="integer", example=5),
 *         @OA\Property(property="earnings", type="number", format="float", example=2300.50)
 *     )
 * )
 *
 * @OA\Schema(
 *     schema="PromoterDashboardResponse",
 *     description="Promoter dashboard data",
 *     @OA\Property(property="metrics", type="object",
 *         @OA\Property(property="total_clicks", type="integer", example=587),
 *         @OA\Property(property="total_referrals", type="integer", example=42),
 *         @OA\Property(property="total_earnings", type="number", format="float", example=1250.50),
 *         @OA\Property(property="pending_earnings", type="number", format="float", example=150.75),
 *         @OA\Property(property="this_month_clicks", type="integer", example=89),
 *         @OA\Property(property="this_month_referrals", type="integer", example=7),
 *         @OA\Property(property="conversion_rate", type="number", format="float", example=7.16)
 *     ),
 *     @OA\Property(property="recent_commissions", type="array", @OA\Items(ref="#/components/schemas/Commission")),
 *     @OA\Property(property="wallet", ref="#/components/schemas/Wallet")
 * )
 *
 * @OA\Schema(
 *     schema="CommissionRejectRequest",
 *     description="Request body for rejecting a commission",
 *     required={"reason"},
 *     @OA\Property(property="reason", type="string", example="Duplicate entry - already credited")
 * )
 *
 * @OA\Schema(
 *     schema="MarkPaidRequest",
 *     description="Request body for marking a commission or withdrawal as paid",
 *     required={"transaction_reference"},
 *     @OA\Property(property="transaction_reference", type="string", example="TXN-20260722-001")
 * )
 *
 * @OA\Schema(
 *     schema="WithdrawalRejectRequest",
 *     description="Request body for rejecting a withdrawal",
 *     required={"reason"},
 *     @OA\Property(property="reason", type="string", example="Insufficient verified balance")
 * )
 */
class SwaggerAnnotations
{
    // This class is for Swagger annotations only
}

<?php
namespace OtpLoginPro\WhmcsOtp\Support;

if (!defined('WHMCS')) {
    http_response_code(403);
    exit;
}

use OtpLoginPro\WhmcsOtp\Infrastructure\Persistence\SettingsRepository;
use WHMCS\Database\Capsule;

/**
 * Creates addon-owned database tables and seeds safe defaults.
 */
final class Installer
{
    /**
     * Create required tables and initial configuration.
     *
     * @return array<string,string>
     */
    public static function activate()
    {
        try {
            $schema = Capsule::schema();
            if (!$schema->hasTable('mod_otp_login_pro_settings')) {
                $schema->create('mod_otp_login_pro_settings', function ($table) {
                    $table->increments('id');
                    $table->string('setting_key',191)->unique();
                    $table->text('setting_value')->nullable();
                    $table->tinyInteger('is_secret')->default(0);
                    $table->dateTime('created_at')->nullable();
                    $table->dateTime('updated_at')->nullable();
                });
            }
            if (!$schema->hasTable('mod_otp_login_pro_challenges')) {
                $schema->create('mod_otp_login_pro_challenges', function ($table) {
                    $table->increments('id');
                    $table->string('challenge_token',64)->unique();
                    $table->integer('client_id')->unsigned()->default(0);
                    $table->string('identity_hash',64)->index();
                    $table->string('phone_hash',64);
                    $table->string('session_hash',64)->nullable()->index();
                    $table->smallInteger('otp_length')->unsigned()->nullable();
                    $table->text('mobile_cipher')->nullable();
                    $table->string('otp_hash',255);
                    $table->dateTime('expires_at')->index();
                    $table->dateTime('resend_available_at');
                    $table->smallInteger('attempts')->unsigned()->default(0);
                    $table->smallInteger('max_attempts')->unsigned()->default(5);
                    $table->string('status',16)->default('pending')->index();
                    $table->string('ip_hash',64)->index();
                    $table->string('provider',32)->nullable();
                    $table->string('provider_message_id',191)->nullable();
                    $table->dateTime('created_at')->index();
                    $table->dateTime('verified_at')->nullable();
                });
            }
            if (!$schema->hasTable('mod_otp_login_pro_audit')) {
                $schema->create('mod_otp_login_pro_audit', function ($table) {
                    $table->increments('id');
                    $table->string('event_name',64)->index();
                    $table->string('status',16)->index();
                    $table->integer('client_id')->unsigned()->nullable()->index();
                    $table->string('identity_hash',64)->nullable();
                    $table->string('ip_hash',64)->nullable()->index();
                    $table->string('session_hash',64)->nullable()->index();
                    $table->text('message')->nullable();
                    $table->dateTime('created_at')->index();
                });
            }
            if (!$schema->hasTable('mod_otp_login_pro_rate_limits')) {
                $schema->create('mod_otp_login_pro_rate_limits', function ($table) {
                    $table->increments('id');
                    $table->string('bucket_key',64)->unique();
                    $table->integer('counter')->unsigned()->default(0);
                    $table->dateTime('window_started_at')->index();
                    $table->dateTime('expires_at')->index();
                    $table->dateTime('updated_at')->nullable();
                });
            }
            if (!$schema->hasTable('mod_otp_login_pro_messages')) {
                $schema->create('mod_otp_login_pro_messages', function ($table) {
                    $table->increments('id');
                    $table->integer('client_id')->unsigned()->nullable()->index();
                    $table->string('mobile_masked',32)->nullable();
                    $table->string('provider',32)->nullable()->index();
                    $table->string('mode',16)->nullable()->index();
                    $table->string('purpose',16)->default('otp')->index();
                    $table->string('status',16)->default('failure')->index();
                    $table->string('pattern_id',191)->nullable();
                    $table->string('provider_message_id',191)->nullable();
                    $table->text('detail')->nullable();
                    $table->string('delivery_status',32)->nullable()->index();
                    $table->string('delivery_provider_label',191)->nullable();
                    $table->dateTime('delivery_checked_at')->nullable();
                    $table->dateTime('created_at')->index();
                });
            }
            if (!$schema->hasTable('mod_otp_login_pro_profiles')) {
                $schema->create('mod_otp_login_pro_profiles', function ($table) {
                    $table->increments('id');
                    $table->integer('client_id')->unsigned()->unique();
                    $table->string('mobile_hash',64)->index();
                    $table->string('placeholder_email',191)->nullable();
                    $table->string('status',16)->default('pending')->index();
                    $table->dateTime('created_at')->nullable()->index();
                    $table->dateTime('updated_at')->nullable();
                    $table->dateTime('completed_at')->nullable();
                });
            }
            if (!$schema->hasTable('mod_otp_login_pro_support_requests')) {
                $schema->create('mod_otp_login_pro_support_requests', function ($table) {
                    $table->increments('id');
                    $table->string('reference',40)->unique();
                    $table->integer('admin_id')->unsigned()->default(0)->index();
                    $table->string('admin_email',191)->nullable();
                    $table->string('subject',191);
                    $table->string('status',16)->default('pending')->index();
                    $table->string('provider',64)->nullable();
                    $table->text('attachment_names')->nullable();
                    $table->text('attachment_meta')->nullable();
                    $table->text('error_message')->nullable();
                    $table->dateTime('created_at')->index();
                    $table->dateTime('sent_at')->nullable();
                });
            }

            $repo = new SettingsRepository(new Crypto());
            $defaults = array(
                'enabled'=>'0',
                'provider'=>'',
                'api_key_provider'=>'',
                'sms_mode'=>'',
                'sender'=>'',
                'pattern_id'=>'',
                'pattern_variables_json'=>'{"code":"{otp}"}',
                'text_message'=>'',
                'mobile_source'=>'',
                'mobile_field_id'=>'0',
                'theme_auto_adapt'=>'1',
                'default_login_method'=>'otp',
                'otp_length'=>'6',
                'otp_ttl_seconds'=>'180',
                'resend_cooldown_seconds'=>'60',
                'max_verify_attempts'=>'5',
                'hourly_identity_limit'=>'5',
                'hourly_ip_limit'=>'20',
                'security_hmac_key'=>'',
                'request_session_hourly_limit'=>'10',
                'request_client_hourly_limit'=>'5',
                'resend_identity_hourly_limit'=>'3',
                'resend_ip_hourly_limit'=>'12',
                'resend_session_hourly_limit'=>'6',
                'verify_identity_10m_limit'=>'12',
                'verify_ip_10m_limit'=>'60',
                'verify_session_10m_limit'=>'30',
                'global_request_minute_limit'=>'600',
                'global_request_hourly_limit'=>'10000',
                'global_verify_minute_limit'=>'900',
                'global_verify_hourly_limit'=>'15000',
                'global_send_minute_limit'=>'120',
                'global_send_hourly_limit'=>'1000',
                'global_registration_hourly_limit'=>'100',
                'global_registration_daily_limit'=>'500',
                'ippanel_base_url'=>'https://edge.ippanel.com/v1/api',
                'generic_url'=>'',
                'generic_method'=>'POST_JSON',
                'generic_headers_json'=>'{"Authorization":"{{api_key}}"}',
                'generic_body_template'=>'{"mobile":"{{mobile}}","code":"{{otp}}"}',
                'generic_message_id_path'=>'',
                'generic_status_url'=>'',
                'generic_status_path'=>'',
                'generic_status_map_json'=>'{"delivered":"delivered","failed":"not_delivered"}',
                'generic_balance_url'=>'',
                'generic_balance_path'=>'',
                'generic_balance_unit'=>'',
                'balance_provider'=>'',
                'balance_value'=>'',
                'balance_unit'=>'',
                'balance_updated_at'=>'',
                'balance_checked_at'=>'',
                'balance_last_status'=>'',
                'support_mail_transport'=>'smtp',
            );
            foreach ($defaults as $key=>$value) {
                if ($repo->get($key,null) === null) {
                    $repo->set($key,$value,$key === 'security_hmac_key');
                }
            }
            self::ensureSecurityKey($repo);
            self::hardenSecuritySettings($repo);
            self::ensureSchema();
            ModuleLogger::event('module.schema.ready', array('version'=>Product::VERSION), array('result'=>'success'));
            return array('status'=>'success','description'=>Lang::t('activation_success'));
        } catch (\Exception $e) {
            ModuleLogger::event('module.schema.error', array('version'=>Product::VERSION), array('result'=>'failure','message'=>$e->getMessage()));
            return array('status'=>'error','description'=>Lang::t('activation_failed'));
        }
    }

    /**
     * Apply additive schema changes required by the current release.
     *
     * This method is intentionally idempotent so replacing addon files on an
     * already activated WHMCS installation does not require deactivation.
     *
     * @return void
     */
    public static function ensureSchema()
    {
        $schema = Capsule::schema();

        if ($schema->hasTable('mod_otp_login_pro_challenges')) {
            // Legacy pending challenges predate session binding and keyed OTP hashes.
            // Invalidate them during the security upgrade instead of carrying a weaker
            // verification path across releases.
            try {
                Capsule::table('mod_otp_login_pro_challenges')
                    ->whereIn('status', array('pending','verifying'))
                    ->whereNull('otp_length')
                    ->update(array('status'=>'superseded'));
            } catch (\Exception $e) {
                ModuleLogger::event('module.schema.challenge_invalidation_warning', array(), array('result'=>'warning','message'=>$e->getMessage()));
            } catch (\Throwable $e) {
                ModuleLogger::event('module.schema.challenge_invalidation_warning', array(), array('result'=>'warning','message'=>$e->getMessage()));
            }
            if (!$schema->hasColumn('mod_otp_login_pro_challenges', 'session_hash')) {
                $schema->table('mod_otp_login_pro_challenges', function ($table) { $table->string('session_hash',64)->nullable()->index(); });
            }
            if (!$schema->hasColumn('mod_otp_login_pro_challenges', 'otp_length')) {
                $schema->table('mod_otp_login_pro_challenges', function ($table) { $table->smallInteger('otp_length')->unsigned()->nullable(); });
            }
        }

        if ($schema->hasTable('mod_otp_login_pro_audit')) {
            if (!$schema->hasColumn('mod_otp_login_pro_audit', 'session_hash')) {
                $schema->table('mod_otp_login_pro_audit', function ($table) { $table->string('session_hash',64)->nullable()->index(); });
            }
            self::ensureIndex('mod_otp_login_pro_challenges', 'otp_challenge_expires_idx', array('expires_at'));
            self::ensureIndex('mod_otp_login_pro_audit', 'otp_audit_identity_idx', array('identity_hash'));
            self::ensureIndex('mod_otp_login_pro_audit', 'otp_audit_ip_idx', array('ip_hash'));
        }

        if (!$schema->hasTable('mod_otp_login_pro_rate_limits')) {
            $schema->create('mod_otp_login_pro_rate_limits', function ($table) {
                $table->increments('id');
                $table->string('bucket_key',64)->unique();
                $table->integer('counter')->unsigned()->default(0);
                $table->dateTime('window_started_at')->index();
                $table->dateTime('expires_at')->index();
                $table->dateTime('updated_at')->nullable();
            });
        }

        if ($schema->hasTable('mod_otp_login_pro_challenges')
            && !$schema->hasColumn('mod_otp_login_pro_challenges', 'mobile_cipher')) {
            $schema->table('mod_otp_login_pro_challenges', function ($table) {
                $table->text('mobile_cipher')->nullable();
            });
        }

        if (!$schema->hasTable('mod_otp_login_pro_profiles')) {
            $schema->create('mod_otp_login_pro_profiles', function ($table) {
                $table->increments('id');
                $table->integer('client_id')->unsigned()->unique();
                $table->string('mobile_hash',64)->index();
                $table->string('placeholder_email',191)->nullable();
                $table->string('status',16)->default('pending')->index();
                $table->dateTime('created_at')->nullable()->index();
                $table->dateTime('updated_at')->nullable();
                $table->dateTime('completed_at')->nullable();
            });
        }

        if (!$schema->hasTable('mod_otp_login_pro_support_requests')) {
            $schema->create('mod_otp_login_pro_support_requests', function ($table) {
                $table->increments('id');
                $table->string('reference',40)->unique();
                $table->integer('admin_id')->unsigned()->default(0)->index();
                $table->string('admin_email',191)->nullable();
                $table->string('subject',191);
                $table->string('status',16)->default('pending')->index();
                $table->string('provider',64)->nullable();
                $table->text('attachment_names')->nullable();
                $table->text('attachment_meta')->nullable();
                $table->text('error_message')->nullable();
                $table->dateTime('created_at')->index();
                $table->dateTime('sent_at')->nullable();
            });
        }

        if ($schema->hasTable('mod_otp_login_pro_support_requests')
            && !$schema->hasColumn('mod_otp_login_pro_support_requests', 'attachment_meta')) {
            $schema->table('mod_otp_login_pro_support_requests', function ($table) {
                $table->text('attachment_meta')->nullable();
            });
        }

        if (!$schema->hasTable('mod_otp_login_pro_messages')) {
            $schema->create('mod_otp_login_pro_messages', function ($table) {
                $table->increments('id');
                $table->integer('client_id')->unsigned()->nullable()->index();
                $table->string('mobile_masked',32)->nullable();
                $table->string('provider',32)->nullable()->index();
                $table->string('mode',16)->nullable()->index();
                $table->string('purpose',16)->default('otp')->index();
                $table->string('status',16)->default('failure')->index();
                $table->string('pattern_id',191)->nullable();
                $table->string('provider_message_id',191)->nullable();
                $table->text('detail')->nullable();
                $table->string('delivery_status',32)->nullable()->index();
                $table->string('delivery_provider_label',191)->nullable();
                $table->dateTime('delivery_checked_at')->nullable();
                $table->dateTime('created_at')->index();
            });
        }
        if (!$schema->hasColumn('mod_otp_login_pro_messages', 'delivery_status')) {
            $schema->table('mod_otp_login_pro_messages', function ($table) {
                $table->string('delivery_status',32)->nullable()->index();
            });
        }
        if (!$schema->hasColumn('mod_otp_login_pro_messages', 'delivery_provider_label')) {
            $schema->table('mod_otp_login_pro_messages', function ($table) {
                $table->string('delivery_provider_label',191)->nullable();
            });
        }
        if (!$schema->hasColumn('mod_otp_login_pro_messages', 'delivery_checked_at')) {
            $schema->table('mod_otp_login_pro_messages', function ($table) {
                $table->dateTime('delivery_checked_at')->nullable();
            });
        }

        // Keep file-only upgrades idempotent by initializing unified-login settings.
        if ($schema->hasTable('mod_otp_login_pro_settings')) {
            $repo = new SettingsRepository(new Crypto());
            if ($repo->get('theme_auto_adapt', null) === null) {
                $repo->set('theme_auto_adapt', '1', false);
            }
            if ($repo->get('default_login_method', null) === null) {
                $repo->set('default_login_method', 'otp', false);
            }
            if ($repo->get('support_mail_transport', null) === null) {
                $repo->set('support_mail_transport', 'smtp', false);
            }
            $legacyTransport = (string) $repo->get('support_mail_transport', 'smtp');
            if ($legacyTransport === 'whmcs') {
                $repo->set('support_mail_transport', 'smtp', false);
            }
            $securityDefaults = array(
                'request_session_hourly_limit'=>'10','request_client_hourly_limit'=>'5',
                'resend_identity_hourly_limit'=>'3','resend_ip_hourly_limit'=>'12','resend_session_hourly_limit'=>'6',
                'verify_identity_10m_limit'=>'12','verify_ip_10m_limit'=>'60','verify_session_10m_limit'=>'30',
                'global_send_minute_limit'=>'120','global_send_hourly_limit'=>'1000',
                'global_registration_hourly_limit'=>'100','global_registration_daily_limit'=>'500'
            );
            foreach ($securityDefaults as $key=>$value) {
                if ($repo->get($key, null) === null) { $repo->set($key, $value, false); }
            }
            self::ensureSecurityKey($repo);
            self::hardenSecuritySettings($repo);
            if (!in_array((string)$repo->get('generic_method','POST_JSON'), array('POST_JSON','POST_FORM'), true)) {
                $repo->set('generic_method','POST_JSON',false);
            }
        }
    }

    /** Ensure a per-install high-entropy HMAC key exists. @param SettingsRepository $repo @return void */
    private static function ensureSecurityKey(SettingsRepository $repo)
    {
        $key = (string) $repo->get('security_hmac_key', '');
        if (strlen($key) >= 32) { return; }
        $repo->set('security_hmac_key', base64_encode(random_bytes(32)), true);
    }

    /** Clamp legacy settings to the secure envelope without resetting stricter customer values. */
    private static function hardenSecuritySettings(SettingsRepository $repo)
    {
        $values = array(
            'otp_length'=>array(6,8,6),
            'otp_ttl_seconds'=>array(60,300,180),
            'resend_cooldown_seconds'=>array(30,600,60),
            'max_verify_attempts'=>array(2,5,5),
            'hourly_identity_limit'=>array(1,10,5),
            'hourly_ip_limit'=>array(5,60,20),
        );
        foreach ($values as $key=>$bounds) {
            $raw = $repo->get($key, null);
            if ($raw === null || !preg_match('/^[0-9]+$/D', (string) $raw)) {
                $repo->set($key, (string) $bounds[2], false);
                continue;
            }
            $value = (int) $raw;
            $safe = min((int)$bounds[1], max((int)$bounds[0], $value));
            if ($safe !== $value) { $repo->set($key, (string) $safe, false); }
        }
    }

    /** Add a single-column security/performance index only when that column is not indexed already. */
    private static function ensureIndex($table, $index, array $columns)
    {
        try {
            if (count($columns) !== 1) { return; }
            $column = (string) $columns[0];
            $row = Capsule::selectOne(
                'SELECT COUNT(1) AS c FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?',
                array((string)$table, $column)
            );
            if ($row && (int)$row->c > 0) { return; }
            Capsule::schema()->table((string)$table, function ($blueprint) use ($column, $index) {
                $blueprint->index(array($column), (string)$index);
            });
        } catch (\Exception $e) {
            ModuleLogger::event('module.schema.index_warning', array('table'=>$table,'index'=>$index), array('result'=>'warning','message'=>$e->getMessage()));
        } catch (\Throwable $e) {
            ModuleLogger::event('module.schema.index_warning', array('table'=>$table,'index'=>$index), array('result'=>'warning','message'=>$e->getMessage()));
        }
    }

    /**
     * Preserve addon data on deactivation.
     *
     * @return array<string,string>
     */
    public static function deactivate()
    {
        return array('status'=>'success','description'=>Lang::t('deactivation_success'));
    }
}

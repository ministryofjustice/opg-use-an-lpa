variable "pagerduty_token" {
  type        = string
  description = "PagerDuty API token"
}

variable "container_version" {
  type        = string
  default     = "latest"
  description = "The version of the ECS container images to deploy"
}

variable "admin_container_version" {
  type        = string
  default     = "latest"
  description = "The version of the admin container image to deploy"
}

variable "gotenberg_tag" {
  type        = string
  default     = null
  description = "Gotenberg image tag to deploy when not using the latest green build"
}

variable "use_gotenberg_latest_green" {
  type        = bool
  default     = false
  description = "Read the shared latest-green Gotenberg build"
}

variable "public_access_enabled" {
  type        = bool
  default     = false
  description = "Whether to enable public access from the Internet to the front end via an ALB"
}

variable "environments" {
  type = map(
    object({
      account_id   = string
      account_name = string
      autoscaling = object({
        use = object({
          minimum = number
          maximum = number
        })
        view = object({
          minimum = number
          maximum = number
        })
        api = object({
          minimum = number
          maximum = number
        })
        pdf = object({
          minimum = number
          maximum = number
        })
        admin = object({
          minimum = number
          maximum = number
        })
        gotenberg = object({
          minimum = number
          maximum = number
        })
      })
      cookie_expires_use                               = number
      cookie_expires_view                              = number
      create_dashboard                                 = bool
      create_onelogin_dashboard                        = bool
      cloudwatch_application_insights_enabled          = bool
      cloudwatch_anomaly_detection_alarms_enabled      = bool
      csp_enforce                                      = string
      csp_auth_domain                                  = string
      csp_iap_domain                                   = string
      event_bus_enabled                                = bool
      extended_support_alerts_enabled                  = bool
      google_analytics_id_use                          = string
      google_analytics_id_view                         = string
      gotenberg_read_only_root_enabled                 = bool
      gov_uk_onelogin_client_id_secret_name            = string
      gov_uk_onelogin_identity_public_key_secret_name  = string
      gov_uk_onelogin_identity_private_key_secret_name = string
      gov_uk_onelogin_discovery_url                    = string
      is_production                                    = bool
      log_retention_in_days                            = number
      logging_level                                    = number
      lpa_codes_endpoint                               = string
      lpa_data_store_endpoint                          = string
      lpa_data_store_secret_name                       = string
      iap_images_endpoint                              = string
      lpas_collection_endpoint                         = string
      mock_onelogin_enabled                            = bool
      pagerduty_service_name                           = string
      pagerduty_service_id                             = string
      route53_health_checks_enabled                    = bool
      session_expires_use                              = number
      session_expires_view                             = number
      session_expires_admin                            = number
      session_expiry_warning                           = number
      ship_metrics_queue_enabled                       = bool
      sirius_account_id                                = string
      lpa_store_account_id                             = string
      receive_account_ids                              = list(string)
      load_balancer_deletion_protection_enabled        = bool
      notify_key_secret_name                           = string
      associate_alb_with_waf_web_acl_enabled           = bool
      deploy_opentelemetry_sidecar                     = bool
      fargate_spot                                     = bool
      unused_accounts_lambda                           = bool
      dynamodb_alarms_enabled                          = bool
      application_flags = object({
        allow_meris_lpas       = bool
        support_datastore_lpas = bool
        paper_verification     = bool
      })
      dynamodb_backups = object({
        backups_enabled                 = bool
        cross_account_backup_enabled    = bool
        daily_backup_deletion_in_days   = number
        daily_cold_storage_in_days      = number
        enable_vault_lock               = bool
        monthly_backup_deletion_in_days = number
        monthly_cold_storage_in_days    = number
        region_replication_enabled      = bool
        vault_lock_min_retention_days   = number
        vault_lock_max_retention_days   = number
      })
      dynamodb_tables = object({
        cmk_encryption_enabled              = bool
        deletion_protection_enabled         = bool
        replica_deletion_protection_enabled = bool
        actor_codes = object({
          name = string
        })
        actor_users = object({
          name = string
        })
        viewer_codes = object({
          name = string
        })
        viewer_activity = object({
          name = string
        })
        user_lpa_actor_map = object({
          name = string
        })
        stats = object({
          name = string
        })
      }),
      regions = map(
        object({
          enabled    = bool   // Are we creating resources other than DynamoDB tables in this region? (e.g. ECS services, ALBs, etc.)
          name       = string // The name of the region (e.g. eu-west-2)
          is_active  = bool   // Is this the region that is currently receiving traffic? Only one region should be active at a time.
          is_primary = bool   // Is this the region where the primary DynamoDB tables are located? The primary region should not be changed once set.
        })
      )
    })
  )
  description = "A map of environment names to environment configurations"
}

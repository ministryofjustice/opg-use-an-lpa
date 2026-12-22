variable "account_name" {
  description = "The name of the AWS account."
  type        = string
}

variable "admin_cognito" {
  description = "Settings for the AWS Cognito to use for the admin interface."
  type = object({
    id                          = string
    user_pool_id                = string
    user_pool_domain_name       = string
    user_pool_client_secret     = string
    user_pool_id_token_validity = string
  })
  sensitive = true
}

variable "admin_container_version" {
  description = "The image tag to use for the admin container."
  type        = string
}

variable "cloudwatch_application_insights_enabled" {
  description = "Whether to turn on Application Insights for the environment."
  type        = bool
}

variable "associate_alb_with_waf_web_acl_enabled" {
  description = "Whether or not to associate the ALBs with the WAF web ACL."
  type        = bool
}

variable "autoscaling" {
  description = "The min and max number of instances to run for each ECS service."
  type = map(object({
    minimum = number
    maximum = number
  }))
}

variable "capacity_provider" {
  description = "The capacity provider to use for the ECS services."
  type        = string
}

variable "container_version" {
  description = "The image tag to use for the containers."
  type        = string
}

variable "cookie_expires_use" {
  description = "The number of seconds before the cookie expires for the use service."
  type        = string
}

variable "cookie_expires_view" {
  description = "The number of seconds before the cookie expires for the viewer service."
  type        = number
}

variable "create_dashboard" {
  description = "Whether or not to create the CloudWatch dashboard."
  type        = bool
  default     = false
}

variable "create_onelogin_dashboard" {
  description = "Whether or not to create the One Login CloudWatch dashboard."
  type        = bool
  default     = false
}

variable "csp_enforce" {
  description = "Whether or not enforce CSP decisions made by the users browser, or report (false)."
  type        = bool
  default     = false
}

variable "csp_auth_domain" {
  description = "The domain that user will be directed to for authentication."
  type        = string
}

variable "csp_iap_domain" {
  description = "The domain that the user will be directed to do download/view I&P images."
  type        = string
}

variable "dns_namespace_env" {
  description = "The environment to use for the DNS namespace."
  type        = string
}

variable "dynamodb_alarms_enabled" {
  description = "Whether to create DynamoDB alarms."
  type        = bool
}

variable "dynamodb_tables" {
  description = "The DynamoDB tables to use."
  type = map(object({
    name = string
    arn  = string
  }))
}

variable "ecs_execution_role" {
  description = "The ECS execution role to use."
  type = object({
    name = string
    arn  = string
    id   = string
  })
}

variable "ecs_task_roles" {
  description = "The ECS task roles to use."
  type = map(object({
    name = string
    arn  = string
    id   = string
  }))
}

variable "environment_name" {
  description = "The name of the environment"
  type        = string
}

variable "event_bus_enabled" {
  description = "Whether to enable the event bus"
  type        = bool
  default     = false
}

variable "event_reciever_kms_key_arn" {
  description = "The KMS key to use for the event bus"
  type        = string
}

variable "feature_flags" {
  description = "The feature flags to use."
  type        = map(string)
}

variable "google_analytics_id_use" {
  description = "The Google Analytics ID to use for the use service."
  type        = string
}

variable "google_analytics_id_view" {
  description = "The Google Analytics ID to use for the viewer service."
  type        = string
}

variable "gov_uk_onelogin_client_id_secret_name" {
  description = "The the name of the secret containing the OneLogin client id"
  type        = string
}

variable "gov_uk_onelogin_identity_public_key_secret_name" {
  description = "The the name of the secret containing the OneLogin identity public key"
  type        = string
}

variable "gov_uk_onelogin_identity_private_key_secret_name" {
  description = "The the name of the secret containing the OneLogin identity private key"
  type        = string
}

variable "gov_uk_onelogin_discovery_url" {
  description = "The discovery url used by the One Login OIDC authentication process."
  type        = string
}

variable "health_check_sns_topic" {
  description = "The ARN of the SNS topic to use for health checks."
  type        = string
}

variable "iap_images_endpoint" {
  description = "The endpoint to use for IAP images."
  type        = string
}

variable "logging_level" {
  description = "The logging level to use for the applications."
  type        = string
}

variable "log_retention_days" {
  description = "The number of days to retain logs for."
  type        = number
}

variable "lpa_codes_endpoint" {
  description = "The endpoint to use for LPA codes."
  type        = string
}

variable "lpas_collection_endpoint" {
  description = "The endpoint to use for LPAs collection."
  type        = string
}

variable "lpa_data_store_endpoint" {
  description = "The endpoint to use for LPA Data Store"
  type        = string
}

variable "lpa_data_store_secret_name" {
  description = "The name of the secret containing the LPA Data Store API key."
  type        = string
}

variable "load_balancer_deletion_protection_enabled" {
  description = "Whether or not deletion protection should be enabled for the load balancers."
  type        = bool
  default     = false
}

variable "receive_account_ids" {
  description = "The account ID of the MLPA account."
  type        = list(string)
}

variable "mock_onelogin_enabled" {
  description = "Whether or not to enable the mock One Login service."
  type        = bool
}

variable "mock_onelogin_service_container_version" {
  description = "Container version for the mock-onelogin service"
  type        = string
}

variable "shared_load_balancers_enabled" {
  description = "Whether to use the shared account-level load balancers."
  type        = bool
}

variable "route53_health_checks_enabled" {
  description = "Whether to enable Route 53 health checks."
  type        = bool
}

variable "moj_sites" {
  description = "A list of MOJ IP addresses used by security groups to allow access to the admin interface and non-production environments."
  type        = list(string)
}

variable "notify_key_secret_name" {
  description = "The name of the secret containing the Notify API key."
  type        = string
}

variable "pagerduty_service_id" {
  description = "The ID of the PagerDuty service to use."
  type        = string
}

variable "parameter_store_arns" {
  description = "The ARNs of the Parameter Store parameters to use."
  type        = list(string)
}

variable "public_access_enabled" {
  description = "Whether or not the front ECS services should be publicly accessible via the ALBs."
  type        = bool
  default     = false
}

variable "regions" {
  description = "Information about which regions are being used"
  type = map(object({
    is_primary = bool
    is_active  = bool
  }))

  validation {
    condition     = length([for region in keys(var.regions) : region if var.regions[region].is_primary]) == 1
    error_message = "One (and only one) region must be marked as primary"
  }

  validation {
    condition     = length([for region in keys(var.regions) : region if var.regions[region].is_active]) == 1
    error_message = "One (and only one) region must be marked as active"
  }
}

variable "session_expires_use" {
  description = "The number of seconds before the session expires for the use service."
  type        = string
}

variable "session_expires_view" {
  description = "The number of seconds before the session expires for the viewer service."
  type        = number
}

variable "session_expiry_warning" {
  description = "The number of seconds before the session expires to show the warning for the viewer service."
  type        = string
}

# variable "ship_metrics_queue_enabled" {
#   description = "Whether or not to forward metrics to opg-metrics"
#   type        = bool
#   default     = false
# }

variable "sirius_account_id" {
  description = "The AWS ID of the Sirius account."
  type        = string
}

variable "lpa_store_account_id" {
  description = "The AWS ID of the LPA store account"
  type        = string
}

variable "region_name" {
  description = "The AWS region"
  type        = string
}

variable "default_tags" {
  description = "Default tags to apply to all resources"
  type        = map(string)
}

variable "gotenberg_tag" {
  description = "The image tag for Gotenberg"
  type        = string
}

variable "gotenberg_read_only_root_enabled" {
  description = "Whether to make the Gotenberg container root filesystem read-only."
  type        = bool
}

variable "cloudwatch_anomaly_detection_alarms_enabled" {
  type = bool
}

variable "extended_support_alerts_enabled" {
  type = bool
}

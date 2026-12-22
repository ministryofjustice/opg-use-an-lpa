locals {
  environment_name              = lower(replace(terraform.workspace, "_", "-"))
  environment                   = contains(keys(var.environments), local.environment_name) ? var.environments[local.environment_name] : var.environments["default"]
  shared_load_balancers_enabled = local.environment_name != "development" && !contains(keys(var.environments), local.environment_name)
  dns_namespace_env             = local.environment.account_name == "production" ? "" : "${local.environment_name}."
  capacity_provider             = local.environment.fargate_spot ? "FARGATE_SPOT" : "FARGATE"
  region                        = data.aws_region.current.region

  mandatory_moj_tags = {
    business-unit    = "OPG"
    application      = "use-an-lpa"
    environment-name = local.environment_name
    owner            = "Sarah Mills: sarah.mills@digital.justice.gov.uk"
    is-production    = local.environment.is_production
    service-area     = "POAS"
  }

  optional_tags = {
    infrastructure-support = "OPG Webops: opgteam+use-an-lpa-prod@digital.justice.gov.uk",
    account-name           = local.environment.account_name
  }

  mock_onelogin_version      = "latest"
  gotenberg_tag              = var.use_gotenberg_latest_green ? data.aws_ssm_parameter.gotenberg_version[0].insecure_value : var.gotenberg_tag
  health_check_sns_topic_arn = local.environment.route53_health_checks_enabled ? aws_sns_topic.health_check[0].arn : null

  default_tags = merge(local.mandatory_moj_tags, local.optional_tags)
}

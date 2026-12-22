data "aws_route53_zone" "opg_service_justice_gov_uk" {
  provider = aws.management
  name     = "opg.service.justice.gov.uk"
}

data "aws_route53_zone" "live_service_use_lasting_power_of_attorney" {
  provider = aws.management
  name     = "use-lasting-power-of-attorney.service.gov.uk"
}

data "aws_route53_zone" "live_service_view_lasting_power_of_attorney" {
  provider = aws.management
  name     = "view-lasting-power-of-attorney.service.gov.uk"
}

resource "aws_service_discovery_private_dns_namespace" "internal_ecs" {
  name = "${var.environment_name}.ual.internal.ecs"
  vpc  = data.aws_vpc.main.id

  provider = aws.region
}

module "public_facing_view_lasting_power_of_attorney" {
  source = "./modules/dns"

  dns_namespace_env          = var.dns_namespace_env
  is_active_region           = local.is_active_region
  current_region             = var.region_name
  zone_id                    = data.aws_route53_zone.live_service_view_lasting_power_of_attorney.zone_id
  loadbalancer               = var.shared_load_balancers_enabled ? data.aws_lb.shared_viewer[0] : aws_lb.viewer[0]
  dns_name                   = data.aws_route53_zone.live_service_view_lasting_power_of_attorney.name
  environment_name           = var.environment_name
  create_block_email_records = true

  providers = {
    aws.us-east-1  = aws.us-east-1
    aws.management = aws.management
  }
}

module "viewer_use_my_lpa" {
  source = "./modules/dns"

  dns_namespace_env               = var.dns_namespace_env
  is_active_region                = local.is_active_region
  current_region                  = var.region_name
  zone_id                         = data.aws_route53_zone.opg_service_justice_gov_uk.zone_id
  loadbalancer                    = var.shared_load_balancers_enabled ? data.aws_lb.shared_viewer[0] : aws_lb.viewer[0]
  dns_name                        = "view.lastingpowerofattorney"
  health_check_fqdn               = module.public_facing_view_lasting_power_of_attorney.fqdn
  service_name                    = "viewer"
  create_alarm                    = var.route53_health_checks_enabled
  create_health_check             = var.route53_health_checks_enabled
  environment_name                = var.environment_name
  create_block_email_records      = true
  health_check_sns_topic          = var.health_check_sns_topic
  extended_support_alerts_enabled = var.extended_support_alerts_enabled


  providers = {
    aws.us-east-1  = aws.us-east-1
    aws.management = aws.management
  }
}

module "public_facing_use_lasting_power_of_attorney" {
  source = "./modules/dns"

  dns_namespace_env          = var.dns_namespace_env
  is_active_region           = local.is_active_region
  current_region             = var.region_name
  zone_id                    = data.aws_route53_zone.live_service_use_lasting_power_of_attorney.zone_id
  dns_name                   = data.aws_route53_zone.live_service_use_lasting_power_of_attorney.name
  loadbalancer               = var.shared_load_balancers_enabled ? data.aws_lb.shared_actor[0] : aws_lb.use[0]
  environment_name           = var.environment_name
  create_block_email_records = true

  providers = {
    aws.us-east-1  = aws.us-east-1
    aws.management = aws.management
  }
}

module "actor_use_my_lpa" {
  source = "./modules/dns"

  dns_namespace_env               = var.dns_namespace_env
  is_active_region                = local.is_active_region
  current_region                  = var.region_name
  zone_id                         = data.aws_route53_zone.opg_service_justice_gov_uk.zone_id
  loadbalancer                    = var.shared_load_balancers_enabled ? data.aws_lb.shared_actor[0] : aws_lb.use[0]
  dns_name                        = "use.lastingpowerofattorney"
  health_check_fqdn               = module.public_facing_use_lasting_power_of_attorney.fqdn
  service_name                    = "actor"
  create_alarm                    = var.route53_health_checks_enabled
  create_health_check             = var.route53_health_checks_enabled
  environment_name                = var.environment_name
  extended_support_alerts_enabled = var.extended_support_alerts_enabled
  health_check_sns_topic          = var.health_check_sns_topic

  providers = {
    aws.us-east-1  = aws.us-east-1
    aws.management = aws.management
  }
}

module "admin_use_my_lpa" {
  source = "./modules/dns"

  dns_namespace_env          = var.dns_namespace_env
  is_active_region           = local.is_active_region
  current_region             = var.region_name
  zone_id                    = data.aws_route53_zone.opg_service_justice_gov_uk.zone_id
  loadbalancer               = var.shared_load_balancers_enabled ? data.aws_lb.shared_admin[0] : aws_lb.admin[0]
  service_name               = "admin"
  dns_name                   = "admin.lastingpowerofattorney"
  environment_name           = var.environment_name
  create_block_email_records = true

  providers = {
    aws.us-east-1  = aws.us-east-1
    aws.management = aws.management
  }
}

module "mock_onelogin_use_my_lpa" {
  count  = var.mock_onelogin_enabled ? 1 : 0
  source = "./modules/dns"

  dns_namespace_env          = var.dns_namespace_env
  is_active_region           = local.is_active_region
  current_region             = var.region_name
  zone_id                    = data.aws_route53_zone.opg_service_justice_gov_uk.zone_id
  loadbalancer               = var.shared_load_balancers_enabled ? data.aws_lb.shared_mock_onelogin[0] : aws_lb.mock_onelogin[0]
  service_name               = "mock-onelogin"
  dns_name                   = "mol.lastingpowerofattorney"
  environment_name           = var.environment_name
  create_block_email_records = true

  providers = {
    aws.us-east-1  = aws.us-east-1
    aws.management = aws.management
  }
}

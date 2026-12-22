module "network" {
  source                              = "github.com/ministryofjustice/opg-terraform-aws-firewalled-network?ref=v1.5.0"
  cidr                                = var.network_cidr_block
  enable_dns_hostnames                = true
  enable_dns_support                  = true
  default_security_group_ingress      = []
  default_security_group_egress       = []
  aws_networkfirewall_firewall_policy = aws_networkfirewall_firewall_policy.main
  network_firewall_enabled            = var.account.network_firewall_enabled
  nat_gateway_egress_alarm_config = {
    "alarm_actions" : var.account_name == "development" ? [] : compact([aws_sns_topic.cloudwatch_to_pagerduty.arn, local.extended_support_sns_topic_arn]),
    "datapoints_to_alarm" : "5",
    "evaluation_periods" : "5",
    "threshold" : "1800000"
  }
  shared_firewall_configuration = var.account.shared_firewall_configuration.enabled != true ? null : {
    account_id   = var.account.shared_firewall_configuration.account_id
    account_name = var.account.shared_firewall_configuration.account_name
  }
  aws_availability_zones = var.availability_zones
  aws_region             = var.region_name
  providers = {
    aws = aws.region
  }
}

resource "aws_networkfirewall_firewall_policy" "main" {
  name = "main"

  firewall_policy {
    stateless_default_actions          = ["aws:forward_to_sfe"]
    stateless_fragment_default_actions = ["aws:forward_to_sfe"]

    stateful_engine_options {
      rule_order              = "DEFAULT_ACTION_ORDER"
      stream_exception_policy = "DROP"
    }
    stateful_rule_group_reference {
      resource_arn = aws_networkfirewall_rule_group.rule_file.arn
    }
  }
  provider = aws.region
}

resource "aws_networkfirewall_rule_group" "rule_file" {
  capacity = 100
  name     = "main-${replace(filebase64sha256("${path.module}/network_firewall_rules_${var.default_tags.environment-name}.rules"), "/[^[:alnum:]]/", "")}"
  type     = "STATEFUL"
  rules    = file("${path.module}/network_firewall_rules_${var.default_tags.environment-name}.rules")
  lifecycle {
    create_before_destroy = true
  }
  provider = aws.region
}

data "aws_route_tables" "firewalled_network_application" {
  provider = aws.region
  filter {
    name   = "tag:Name"
    values = ["application-route-table"]
  }
  filter {
    name   = "vpc-id"
    values = [module.network.vpc.id]
  }
}

module "vpc_endpoints" {
  source                          = "./modules/vpc_endpoints"
  vpc_id                          = module.network.vpc.id
  application_subnets_cidr_blocks = module.network.application_subnets[*].cidr_block
  application_subnets_id          = module.network.application_subnets[*].id
  public_subnets_cidr_blocks      = module.network.public_subnets[*].cidr_block
  application_route_tables        = data.aws_route_tables.firewalled_network_application
  management_account_id           = data.aws_caller_identity.management.account_id
  execute_api_account_ids         = [var.account.sirius_account_id, var.account.lpa_store_account_id]
  permitted_s3_buckets            = var.permitted_s3_buckets
  s3_principal_arns = [
    "arn:aws:iam::${var.account.account_id}:role/*",
    "arn:aws:iam::${var.account.sirius_account_id}:role/lpa-iap-request-handler-*",
  ]
  region_name = var.region_name
  providers = {
    aws.region = aws.region
  }
}

#
# Columns come from TCA (Configuration/TCA/webcon_templates_submission.php);
# this only adds the index the retention cleanup filters on (pid IN …, crdate <).
#
CREATE TABLE webcon_templates_submission (
	KEY retention (pid, crdate)
);

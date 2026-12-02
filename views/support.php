<?php
/* multisite : fin de l'accès support (retour à l'administration). POST uniquement ; le début passe par la page Clients. */
if (is_post() && post('act') === 'stop') { ms_support_stop('support_stop'); redirect(url('clients')); }
redirect(url('dashboard'));

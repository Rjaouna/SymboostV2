# Audit UI/UX — Symboost

Inventaire du 12 décembre 2026, extrait de la collection de routes Symfony et de tous les fichiers source. Régénération : `php bin/ui-inventory.php`, puis `python bin/ui-audit.py`.

Les droits ci-dessous sont les attributs et contrôles explicites du contrôleur ; les voters, contrôles de propriétaire et règles de `security.yaml` restent applicables. Une route JSON ou de mutation est inventoriée sans être exécutée pour cet audit. Les e-mails et PDF sont des documents distincts du thème interactif.

## Routes et écrans

| Route / URL | Template | Module | Accès déclaré | Incohérences initiales / composants | Refonte | Desktop | Tablette | Mobile | Fonctionnel |
|---|---|---|---|---|---|---|---|---|---|
| `app_carte_sim_by_type`<br>`/carte/sim/type/{code}` (GET) | `carte_sim/by_type.html.twig` | CarteSim | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_carte_sim_by_format`<br>`/carte/sim/stock/{prefix}` (GET) | `carte_sim/by_format.html.twig` | CarteSim | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_chapelet_stock_list`<br>`/carte/sim/chapelets/{prefix}` (GET) | `chapelet/stock_list.html.twig` | CarteSim | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `api_commandes_statistics`<br>`/api/commandes/statistiques` (GET) | JSON | api | ROLE_ADMIN | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_banner_index`<br>`/banner` (GET) | `banner/index.html.twig` | Banner | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_banner_new`<br>`/banner/banner/new` (ANY) | `banner/new.html.twig` | Banner | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_banner_edit`<br>`/banner/{id}/edit` (GET, POST) | `banner/edit.html.twig` | Banner | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_banner_delete`<br>`/banner/{id}` (POST) | Action / redirection / document | Banner | ROLE_ADMIN | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_bonus_index`<br>`/management/bonus/` (GET) | `bonus/index.html.twig` | Bonus | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_bonus_new`<br>`/management/bonus/new` (GET, POST) | `bonus/new.html.twig`<br>`emails/bonus/index.html.twig` | Bonus | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_bonus_show`<br>`/management/bonus/{id}` (GET) | `bonus/show.html.twig` | Bonus | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_bonus_delete`<br>`/management/bonus/{id}` (POST) | Action / redirection / document | Bonus | ROLE_ADMIN | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_carte_sim_index`<br>`/carte/sim` (GET) | `carte_sim/index.html.twig` | CarteSim | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_cartesim05`<br>`/carte/sim/cartesim05` (GET) | `carte_sim/cartesim05.html.twig` | CarteSim | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_cartesim10`<br>`/carte/sim/cartesim10` (GET) | `carte_sim/cartesim10.html.twig` | CarteSim | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_cartesim15`<br>`/carte/sim/cartesim15` (GET) | `carte_sim/cartesim15.html.twig` | CarteSim | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_cartesim20`<br>`/carte/sim/cartesim20` (GET) | `carte_sim/cartesim20.html.twig` | CarteSim | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_cartesofferts`<br>`/carte/sim/cartesofferts` (GET) | `carte_sim/cartesofferts.html.twig` | CarteSim | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_carte_sim_new`<br>`/carte/sim/new` (GET, POST) | `carte_sim/new.html.twig` | CarteSim | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_carte_sim_legacy_type`<br>`/carte/sim/{legacyCode}` (GET) | Action / redirection / document | CarteSim | ROLE_ADMIN | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_carte_sim_show`<br>`/carte/sim/{id}` (GET) | `carte_sim/show.html.twig` | CarteSim | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_carte_sim_edit`<br>`/carte/sim/{id}/edit` (GET, POST) | `carte_sim/edit.html.twig` | CarteSim | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_carte_sim_delete`<br>`/carte/sim/{id}` (POST) | JSON | CarteSim | ROLE_ADMIN | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_commande_index`<br>`/commande` (GET) | `commande/index.html.twig` | Commande | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_commande_new`<br>`/commande/new` (GET, POST) | `commande/new.html.twig` | Commande | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_commande_show`<br>`/commande/{id}` (GET) | `commande/show.html.twig` | Commande | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_commande_edit`<br>`/commande/{id}/edit` (GET, POST) | `commande/edit.html.twig` | Commande | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_commande_delete`<br>`/commande/{id}` (POST) | JSON | Commande | ROLE_ADMIN | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `commercial_clients`<br>`/commercial/clients` (GET) | `interfaces_commercial/clients.html.twig` | CommercialWorkspace | ROLE_COMMERCIAL | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_chapelet_code_format_index`<br>`/configuration/formats-chapelets` (GET) | `chapelet_code_format/index.html.twig` | Configuration | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_chapelet_code_format_new`<br>`/configuration/formats-chapelets/new` (GET, POST) | `chapelet_code_format/new.html.twig` | Configuration | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_chapelet_code_format_edit`<br>`/configuration/formats-chapelets/{id}/edit` (GET, POST) | `chapelet_code_format/edit.html.twig` | Configuration | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_chapelet_code_format_toggle`<br>`/configuration/formats-chapelets/{id}/activation` (POST) | JSON | Configuration | ROLE_ADMIN | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_chapelet_code_format_delete`<br>`/configuration/formats-chapelets/{id}` (POST) | JSON | Configuration | ROLE_ADMIN | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_syma_business_config_index`<br>`/syma/business/config/` (GET) | `syma_business_config/index.html.twig` | Configuration | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_syma_business_config_new`<br>`/syma/business/config/new` (GET, POST) | `syma_business_config/new.html.twig` | Configuration | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_syma_business_config_lookup_company`<br>`/syma/business/config/lookup-company` (GET) | JSON | Configuration | ROLE_ADMIN | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_syma_business_config_show`<br>`/syma/business/config/{id}` (GET) | `syma_business_config/show.html.twig` | Configuration | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_syma_business_config_edit`<br>`/syma/business/config/{id}/edit` (GET, POST) | `syma_business_config/edit.html.twig` | Configuration | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_syma_business_config_import_sim_types`<br>`/syma/business/config/{id}/sim-types/import` (POST) | Action / redirection / document | Configuration | ROLE_ADMIN | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_syma_business_config_delete`<br>`/syma/business/config/{id}` (POST) | Action / redirection / document | Configuration | ROLE_ADMIN | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_database_reset`<br>`/reset-database` (POST) | JSON | DatabaseReset | ROLE_ADMIN | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `error_404`<br>`/404` (ANY) | `bundles/TwigBundle/Exception/error404.html.twig` | Error | Contexte / ownership / security.yaml | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_espace_users`<br>`/espace/users` (ANY) | `Espace_users/index.html.twig` | EspaceUsers | ROLE_USER | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `generate_all_invoices_fac`<br>`/generate-invoices-fac` (GET, POST) | JSON | Facture | ROLE_ADMIN | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_invoice_pdf_processor`<br>`/invoice/pdf/{id}/processor` (ANY) | `interfaces_users/factures/etats/factures_etat.html.twig` | FactureToPdf | ROLE_USER | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `commercial_invoice_preview`<br>`/advinced/api/commandes/{clientId}/facturation` (GET) | JSON | FieldSaleInvoice | ROLE_COMMERCIAL | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `commercial_invoice_status`<br>`/advinced/api/commandes/{clientId}/facturation/{operationId}` (GET) | JSON | FieldSaleInvoice | ROLE_COMMERCIAL | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `advinced_api_commandes_valider_livraison`<br>`/advinced/api/commandes/{clientId}/valider-livraison` (POST) | JSON | FieldSaleInvoice | ROLE_COMMERCIAL | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `geocoding_update_coordinates`<br>`/geocoding/update-coordinates` (GET, POST) | `maintenance/confirm.html.twig` | Geocoding | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `geoloc_save`<br>`/geoloc/save` (POST) | JSON | Geoloc | Contexte / ownership / security.yaml | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_profile`<br>`/client/profile` (ANY) | `interfaces_users/profile/index.html.twig` | InterfacesUsers | ROLE_USER | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_profile_change_password`<br>`/client/profile/password` (POST) | `interfaces_users/profile/index.html.twig` | InterfacesUsers | ROLE_USER | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_profile_edit`<br>`/client/profile/edit` (ANY) | `interfaces_users/profile/edit.html.twig` | InterfacesUsers | ROLE_USER | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `shipping_address_index`<br>`/client/adresses-livraison` (GET) | `shipping_address/index.html.twig` | InterfacesUsers | ROLE_USER | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `shipping_address_new`<br>`/client/adresses-livraison/nouvelle` (GET, POST) | Action / redirection / document | InterfacesUsers | ROLE_USER | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `shipping_address_edit`<br>`/client/adresses-livraison/{id}/modifier` (GET, POST) | Action / redirection / document | InterfacesUsers | ROLE_USER | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `shipping_address_delete`<br>`/client/adresses-livraison/{id}/supprimer` (POST) | Action / redirection / document | InterfacesUsers | ROLE_USER | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_user_Bonus_Controller`<br>`/userbonus/app/user/Bonus` (ANY) | `interfaces_users/bonus/bonus_manager.html.twig` | InterfacesUsers | ROLE_USER | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `cartesim_purchased`<br>`/cartesim/purchased` (ANY) | `interfaces_users/carte_sim/list.html.twig` | InterfacesUsers | ROLE_USER | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `user_app_commande_index`<br>`/user/commande` (GET) | `interfaces_users/commande/index.html.twig` | InterfacesUsers | ROLE_USER | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `user_app_commande_attente`<br>`/user/commande/attente` (GET) | `interfaces_users/commande/attente.html.twig` | InterfacesUsers | ROLE_USER | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `user_app_commande_encours`<br>`/user/commande/encours` (GET) | `interfaces_users/commande/encours.html.twig` | InterfacesUsers | ROLE_USER | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `user_app_commande_new`<br>`/user/commande/new` (GET, POST) | `interfaces_users/commande/new.html.twig` | InterfacesUsers | ROLE_USER | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `lignes_commande_show`<br>`/commandes/{numeroCommande}/lignes` (ANY) | `interfaces_users/lignes_commande/show.html.twig` | InterfacesUsers | ROLE_USER | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `generate_all_invoices_avv`<br>`/generate-invoices-avv` (POST) | Action / redirection / document | Invoice | ROLE_ADMIN | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `admin_invoice_delivery`<br>`/facture/{id}/livraison` (GET, POST) | `interfaces_admin/factures/delivery.html.twig` | InvoiceDelivery | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_limitation_index`<br>`/limitation` (GET) | `limitation/index.html.twig` | Limitation | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_limitation_new`<br>`/limitation/new` (GET, POST) | `limitation/new.html.twig` | Limitation | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_limitation_show`<br>`/limitation/{id}` (GET) | `limitation/show.html.twig` | Limitation | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_limitation_edit`<br>`/limitation/{id}/edit` (GET, POST) | `limitation/edit.html.twig` | Limitation | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_limitation_delete`<br>`/limitation/{id}` (POST) | JSON | Limitation | ROLE_ADMIN | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `send_email`<br>`/email` (POST) | Action / redirection / document | Mailer | ROLE_ADMIN | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_carte_sim_types_block_index`<br>`/stock/cartes/sim` (GET) | `carte_sim/_block_sim_type.html.twig` | Management | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_bonus_management_redeem`<br>`/management/bonus/management/redeem` (POST) | JSON | Management | ROLE_USER | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `scan_chapelet`<br>`/scan-chapelet` (ANY) | `chapelet/scan.html.twig` | Management | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `api_scan_chapelet`<br>`/api/scan-chapelet` (POST) | JSON | Management | ROLE_ADMIN | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `biper_commande`<br>`/management/list/commande/{clientId}` (ANY) | `interfaces_admin/commandes_validation_api.html.twig` | Management | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `api_commandes_client`<br>`/api/commandes/{clientId}` (GET) | JSON | Management | ROLE_ADMIN | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `advinced_api_commandes_client`<br>`/advinced/api/commandes/{clientId}` (GET) | `interfaces_commercial/_delivery_summary.html.twig` | Management | ROLE_COMMERCIAL | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `api_biper`<br>`/api/biper/{clientId}` (POST) | JSON | Management | ROLE_ADMIN | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `biper_serial_number`<br>`/management/biper/{clientId}/serial-number` (ANY) | `interfaces_admin/commandes_validation.html.twig` | Management | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `Commande_Ligne_Auto_Validato`<br>`/management/commande/{numeroCommande}/ajouter-lignes` (POST) | Action / redirection / document | Management | ROLE_ADMIN | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_facture_list`<br>`/app/factures` (ANY) | `interfaces_admin/factures/index.html.twig` | Management | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_facture_workspace_list`<br>`/app/factures/liste` (GET) | `interfaces_admin/factures/_table.html.twig` | Management | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `facture_update_paiement`<br>`/facture/{id}/update-paiement` (POST) | JSON | Management | ROLE_ADMIN | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_facture_client`<br>`/factures/client` (ANY) | `interfaces_users/factures/index.html.twig` | Management | ROLE_USER | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `facture_client_detail`<br>`/facture/client/{id}` (ANY) | `interfaces_users/factures/show.html.twig` | Management | ROLE_USER | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `commercial_field_invoice`<br>`/commercial/factures/{id}` (GET) | `interfaces_admin/factures/show.html.twig` | Management | ROLE_COMMERCIAL | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `facture_detail`<br>`/facture/{id}` (ANY) | `interfaces_admin/factures/show.html.twig` | Management | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_facture_modal`<br>`/app/factures/{id}/modal` (GET) | `interfaces_admin/factures/_detail.html.twig` | Management | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `management_import_carte_sim`<br>`/management/import/carte-sim` (GET, POST) | `interfaces_admin/import/import.html.twig` | Management | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `reset_user_properties`<br>`/management/reset-user-properties` (POST) | Action / redirection / document | Management | ROLE_ADMIN | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `generate_serial_numbers`<br>`/management/generate-serial-numbers` (ANY) | `serial_generator/index.html.twig` | Management | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `migrate_sim_cards`<br>`/management/migrate-sim-cards` (POST) | JSON | Management | ROLE_ADMIN | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `reset_consommation`<br>`/admin/usages/reset-consommation` (GET, POST) | `maintenance/confirm.html.twig` | Management | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `users_with_orders`<br>`/management/admin/users-with-orders` (ANY) | `interfaces_admin/user_commande_with_orders/index.html.twig` | Management | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `select_advinced_client`<br>`/advinced/select-client` (ANY) | `interfaces_admin/advinced/select_client.html.twig` | Management | ROLE_COMMERCIAL | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `select_advinced_client_for_commercial`<br>`/commercial/advinced/select-client` (ANY) | `interfaces_commercial/select_client.html.twig` | Management | ROLE_COMMERCIAL | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `advinced_biper_commande_comptoir`<br>`/management/advinced/list/commande/comptoir/s45{clientId}214` (ANY) | `interfaces_admin/advinced/ventes_comptoir.html.twig` | Management | ROLE_COMMERCIAL | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `advinced_api_comptoir`<br>`/advinced/api/comptoir/{clientId}` (POST) | JSON | Management | ROLE_COMMERCIAL | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `select_client`<br>`/management/select-client` (ANY) | `interfaces_admin/select_client.html.twig` | Management | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `biper_commande_comptoir`<br>`/management/list/commande/comptoir/{clientId}` (ANY) | `interfaces_admin/ventes_comptoir.html.twig` | Management | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `api_comptoir`<br>`/api/comptoir/{clientId}` (POST) | JSON | Management | ROLE_ADMIN | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `reseller_checkout_status`<br>`/paiement/{id}` (GET) | `checkout/status.html.twig` | OrderCheckout | ROLE_USER | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `reseller_checkout_session`<br>`/paiement/{id}/session` (POST) | JSON | OrderCheckout | ROLE_USER | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `reseller_checkout_cancel`<br>`/paiement/{id}/annuler` (POST) | Action / redirection / document | OrderCheckout | ROLE_USER | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `reseller_checkout_resume`<br>`/paiement/{id}/reprendre` (POST) | Action / redirection / document | OrderCheckout | ROLE_USER | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `stripe_webhook`<br>`/stripe/webhook` (POST) | Action / redirection / document | OrderCheckout | Contexte / ownership / security.yaml | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_pending_sim_cards_index`<br>`/pending/sim/cards` (GET) | `pending_sim_cards/index.html.twig` | PendingSimCards | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_pending_sim_cards_show`<br>`/pending/sim/cards/{id}` (GET) | `pending_sim_cards/show.html.twig` | PendingSimCards | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_pending_sim_cards_delete`<br>`/pending/sim/cards/{id}` (POST) | JSON | PendingSimCards | ROLE_ADMIN | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_generate_qrcode`<br>`/qrcode/generate-qrcode/{id}` (GET) | Action / redirection / document | Qrcode | ROLE_USER | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_quota_index`<br>`/quota` (GET) | `quota/index.html.twig` | Quota | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_quota_new`<br>`/quota/new` (GET, POST) | `quota/new.html.twig` | Quota | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_quota_show`<br>`/quota/{id}` (GET) | `quota/show.html.twig` | Quota | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_quota_edit`<br>`/quota/{id}/edit` (GET, POST) | `quota/edit.html.twig` | Quota | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_quota_delete`<br>`/quota/{id}` (POST) | JSON | Quota | ROLE_ADMIN | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_register`<br>`/register` (GET, POST) | `registration/email_verification.html.twig` | Registration | Contexte / ownership / security.yaml | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_register_check_email`<br>`/register/check-email` (GET) | `registration/check_email.html.twig` | Registration | Contexte / ownership / security.yaml | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_register_verify_email`<br>`/register/continue/{token}` (GET) | `registration/invalid_link.html.twig` | Registration | Contexte / ownership / security.yaml | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_register_company`<br>`/register/company` (GET, POST) | `registration/company.html.twig` | Registration | Contexte / ownership / security.yaml | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_register_details`<br>`/register/details` (GET, POST) | `registration/details.html.twig` | Registration | Contexte / ownership / security.yaml | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_register_complete`<br>`/register/complete` (GET) | `registration/complete.html.twig` | Registration | Contexte / ownership / security.yaml | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_verify_email`<br>`/verify/email` (GET) | Action / redirection / document | Registration | Contexte / ownership / security.yaml | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_registration_request_cancel`<br>`/app/inscriptions/{id}/annuler` (POST) | Action / redirection / document | RegistrationRequestAdmin | ROLE_ADMIN | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_forgot_password_request`<br>`/reset-password` (ANY) | `reset_password/request.html.twig` | ResetPassword | Contexte / ownership / security.yaml | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_check_email`<br>`/reset-password/check-email` (ANY) | `reset_password/check_email.html.twig` | ResetPassword | Contexte / ownership / security.yaml | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_reset_password`<br>`/reset-password/reset/{token}` (ANY) | `reset_password/reset.html.twig` | ResetPassword | Contexte / ownership / security.yaml | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_login`<br>`/login` (ANY) | `security/login.html.twig` | Security | Contexte / ownership / security.yaml | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_logout`<br>`/logout` (ANY) | Action / redirection / document | Security | Contexte / ownership / security.yaml | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `access_denied`<br>`/access-denied` (ANY) | `security/access_denied.html.twig` | Security | Contexte / ownership / security.yaml | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_add_session`<br>`/add-session` (POST, GET) | Action / redirection / document | Session | Contexte / ownership / security.yaml | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_remove_session`<br>`/remove-session` (POST, GET) | Action / redirection / document | Session | Contexte / ownership / security.yaml | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_sim_type_index`<br>`/sim/type` (GET) | `sim_type/index.html.twig` | SimType | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_sim_type_new`<br>`/sim/type/new` (GET, POST) | `sim_type/new.html.twig` | SimType | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_sim_type_show`<br>`/sim/type/{id}` (GET) | `sim_type/show.html.twig` | SimType | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_sim_type_edit`<br>`/sim/type/{id}/edit` (GET, POST) | `sim_type/edit.html.twig` | SimType | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_sim_type_delete`<br>`/sim/type/{id}` (POST) | JSON | SimType | ROLE_ADMIN | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `surprise_admin_index`<br>`/admin/cadeaux` (GET) | `surprise/admin/index.html.twig` | SurpriseCampaign | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `surprise_admin_new`<br>`/admin/cadeaux/nouvelle` (GET) | Action / redirection / document | SurpriseCampaign | ROLE_ADMIN | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `surprise_admin_create`<br>`/admin/cadeaux/brouillon` (POST) | JSON | SurpriseCampaign | ROLE_ADMIN | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `surprise_admin_step`<br>`/admin/cadeaux/{id}/etape/{step}` (GET) | Action / redirection / document | SurpriseCampaign | ROLE_ADMIN | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `surprise_admin_save`<br>`/admin/cadeaux/{id}/enregistrer/{step}` (POST) | JSON | SurpriseCampaign | ROLE_ADMIN | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `surprise_admin_show`<br>`/admin/cadeaux/{id}` (GET) | `surprise/admin/show.html.twig` | SurpriseCampaign | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `surprise_admin_winners`<br>`/admin/cadeaux/gagnants` (GET) | `surprise/history.html.twig` | SurpriseCampaign | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `surprise_admin_action`<br>`/admin/cadeaux/{id}/action/{action}` (POST) | JSON | SurpriseCampaign | ROLE_ADMIN | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `surprise_gift_available`<br>`/api/cadeaux/disponible` (GET) | JSON | SurpriseGift | ROLE_USER | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `surprise_gift_claim`<br>`/api/cadeaux/{id}/reclamer` (POST) | JSON | SurpriseGift | ROLE_USER | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `surprise_history`<br>`/mes-cadeaux` (GET) | `surprise/history.html.twig` | SurpriseHistory | ROLE_USER | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_syma_business`<br>`/` (ANY) | `syma_business/index.html.twig` | SymaBusiness | ROLE_USER | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `tournee_generate`<br>`/tournee/gestion/generer` (GET, POST) | `tournee/generate.html.twig` | TourManagement | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `tournee_close_all`<br>`/tournee/gestion/cloturer` (POST) | Action / redirection / document | TourManagement | ROLE_ADMIN | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `tournee_cancel_all`<br>`/tournee/gestion/annuler` (POST) | Action / redirection / document | TourManagement | ROLE_ADMIN | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `tournee_index`<br>`/tournee/` (GET) | `tournee/index.html.twig` | Tournee | ROLE_USER | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `tournee_new`<br>`/tournee/new` (GET, POST) | `tournee/_form.html.twig`<br>`tournee/_active_tournees.html.twig`<br>`tournee/new.html.twig` | Tournee | ROLE_USER, ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `tournee_livrer`<br>`/tournee/{id}/livrer` (POST) | Action / redirection / document | Tournee | ROLE_USER | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `tournee_show`<br>`/tournee/tournee/{id}` (GET) | `tournee/show.html.twig` | Tournee | ROLE_USER | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `tournee_delete`<br>`/tournee/tournee/{id}/delete` (POST) | Action / redirection / document | Tournee | ROLE_USER | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_user_index`<br>`/app/utilisateurs` (GET) | `user/index.html.twig` | User | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_user_revendeurs`<br>`/app/utilisateurs/revendeurs` (GET) | `user/revendeurs.html.twig` | User | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_user_commerciaux`<br>`/app/utilisateurs/commeciaux` (GET) | `user/commerciaux.html.twig` | User | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `switch_role`<br>`/app/utilisateurs/switch-role` (POST) | JSON | User | ROLE_ADMIN | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_user_new`<br>`/app/utilisateurs/new` (GET, POST) | `user/new.html.twig` | User | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_user_new_commercial`<br>`/app/utilisateurs/nouveau/commercial` (GET, POST) | `commercial/new.html.twig` | User | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_user_show`<br>`/app/utilisateurs/{id}` (GET) | `user/show.html.twig` | User | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_user_approve`<br>`/app/utilisateurs/{id}/approve` (POST) | `registration/account_approved_credentials_email.html.twig` | User | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_user_deactivate`<br>`/app/utilisateurs/{id}/deactivate` (POST) | JSON | User | ROLE_ADMIN | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_user_edit`<br>`/app/utilisateurs/{id}/edit` (GET, POST) | `user/edit.html.twig` | User | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_user_reset_password`<br>`/app/utilisateurs/{id}/reset-password` (POST) | Action / redirection / document | User | ROLE_ADMIN | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `app_user_delete`<br>`/app/utilisateurs/{id}` (POST) | JSON | User | ROLE_ADMIN | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `zone_index`<br>`/zone/` (GET) | `zone/index.html.twig` | Zone | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `zone_show`<br>`/zone/{id}` (GET) | `zone/show.html.twig` | Zone | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `zone_new`<br>`/zone/new` (GET, POST) | `zone/new.html.twig` | Zone | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `zone_edit`<br>`/zone/{id}/edit` (GET, POST) | `zone/edit.html.twig` | Zone | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `api_commandes_information`<br>`/api/commande` (GET) | JSON | api | ROLE_ADMIN | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `api_dashboard_order_status`<br>`/api/dashboard/commandes` (GET) | JSON | api | ROLE_ADMIN | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `api_user_information`<br>`/api/user` (GET) | JSON | api | ROLE_USER | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `api_reseller_quota`<br>`/api/user/quota` (GET) | JSON | api | ROLE_USER | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `api_users_list`<br>`/api/users` (GET) | JSON | api | ROLE_ADMIN | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `api_users_count_no_code_client`<br>`/api/users/count/no-code-client` (GET) | JSON | api | ROLE_ADMIN | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `api_dashboard_quota_distribution`<br>`/api/dashboard/quotas` (GET) | JSON | api | ROLE_ADMIN | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `api_dashboard_online_clients`<br>`/api/dashboard/clients-connectes` (GET) | JSON | api | ROLE_ADMIN | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `api_cartes_sim_stock_by_type`<br>`/api/cartes-sim/stock-par-type` (GET) | JSON | api | ROLE_ADMIN | Réponse technique ; interface appelante inventoriée séparément | Sans interface propre | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |
| `users_count_no_code_client`<br>`/users/count/no-code-client` (GET) | `interfaces_admin/users_count_no_code_client/index.html.twig` | api | ROLE_ADMIN | Typographie, surfaces, contrôles et rythme ; classes communes | À harmoniser | Non vérifié | Non vérifié | Non vérifié | Non exécuté ici |

## Templates, fragments, modales et documents

Tous les templates, y compris les fragments Ajax, héritages, anciens écrans non directement routés et documents :

| Template | Nature | Dépendances Twig | Styles locaux initiaux | Intégration / vérification |
|---|---|---|---|---|
| `_Sidebars/_banner/_header.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `_Sidebars/_left/_user_informations.html.twig` | Fragment / composant |  | 1 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `_Sidebars/_left/formCommandes.html.twig` | Fragment / composant |  | 2 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `_Sidebars/_left/quotaInformations.html.twig` | Fragment / composant |  | 3 inline / 1 blocs | À harmoniser / vérifier les inclusions |
| `_Sidebars/_left/userInformations.html.twig` | Fragment / composant | _nav/_nav_laterale.html.twig | 2 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `_Sidebars/right/admin/stat_commande_by_status.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `_Sidebars/right/admin/stat_quotas_by_client.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `_Sidebars/right/admin/stat_stock_cartes_sim_by_type.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `_Sidebars/right/statistics.html.twig` | Fragment / composant | _Sidebars/right/admin/stat_quotas_by_client.html.twig, _Sidebars/right/admin/stat_stock_cartes_sim_by_type.html.twig, _Sidebars/right/video.html.twig, _Sidebars/right/user/stat_stack.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `_Sidebars/right/user/stat_stack.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `_Sidebars/right/video.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `_nav/_account_hub.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `_nav/_admin_portal.html.twig` | Fragment / composant | _nav/_portal_topbar.html.twig, _nav/_monthly_usage_confirmation.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `_nav/_commercial_account.html.twig` | Fragment / composant | _nav/_account_hub.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `_nav/_monthly_usage_confirmation.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `_nav/_nav.html.twig` | Fragment / composant | _nav/_navigation_items.html.twig, _nav/_commercial_account.html.twig, _nav/_reseller_account.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `_nav/_nav_laterale.html.twig` | Fragment / composant |  | 0 inline / 1 blocs | À harmoniser / vérifier les inclusions |
| `_nav/_navigation_items.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `_nav/_portal.html.twig` | Fragment / composant | _nav/_portal_topbar.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `_nav/_portal_topbar.html.twig` | Fragment / composant | components/_reseller_quota.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `_nav/_reseller_account.html.twig` | Fragment / composant | _nav/_account_hub.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `auth/layout.html.twig` | Écran / layout | base.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `banner/_delete_form.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `banner/_form.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `banner/assupshow.html.twig` | Écran / layout | base.html.twig, partials/header_card.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `banner/edit.html.twig` | Écran / layout | base.html.twig, partials/header_card.html.twig, banner/_form.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `banner/index.html.twig` | Écran / layout | base.html.twig, partials/header_card.html.twig, partials/empty_state.html.twig, banner/_delete_form.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `banner/new.html.twig` | Écran / layout | base.html.twig, partials/header_card.html.twig, banner/_form.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `base.html.twig` | Fragment / composant | partials/_flash_messages.html.twig, _Sidebars/_banner/_header.html.twig, components/_async_workspace.html.twig, components/_reseller_quota_dialog.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `bonus/_delete_form.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `bonus/_form.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `bonus/_status.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `bonus/asuppedit.html.twig` | Écran / layout | base.html.twig, bonus/_form.html.twig, bonus/_delete_form.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `bonus/asuppshow.html.twig` | Écran / layout | base.html.twig | 1 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `bonus/index.html.twig` | Écran / layout | base.html.twig, partials/header_card.html.twig, bonus/_status.html.twig, bonus/_delete_form.html.twig, partials/empty_state.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `bonus/new.html.twig` | Écran / layout | base.html.twig, partials/header_card.html.twig, bonus/_form.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `bonus/show.html.twig` | Écran / layout | base.html.twig, partials/header_card.html.twig, bonus/_status.html.twig, bonus/_delete_form.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `bundles/EasyAdminBundle/crud/index.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `bundles/TwigBundle/Exception/error403.html.twig` | Écran / layout | base.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `bundles/TwigBundle/Exception/error404.html.twig` | Écran / layout | base.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `carte_sim/_block_sim_type.html.twig` | Écran / layout | base.html.twig, partials/header_card.html.twig, partials/empty_state.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `carte_sim/_delete_form.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `carte_sim/_form.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `carte_sim/_inventory_list.html.twig` | Fragment / composant | partials/header_card.html.twig, partials/_stock_sync_form.html.twig, partials/empty_state.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `carte_sim/by_format.html.twig` | Écran / layout | base.html.twig, carte_sim/_inventory_list.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `carte_sim/by_type.html.twig` | Écran / layout | base.html.twig, carte_sim/_inventory_list.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `carte_sim/cartesim05.html.twig` | Écran / layout | base.html.twig, carte_sim/_inventory_list.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `carte_sim/cartesim10.html.twig` | Écran / layout | base.html.twig, carte_sim/_inventory_list.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `carte_sim/cartesim15.html.twig` | Écran / layout | base.html.twig, carte_sim/_inventory_list.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `carte_sim/cartesim20.html.twig` | Écran / layout | base.html.twig, carte_sim/_inventory_list.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `carte_sim/cartesofferts.html.twig` | Écran / layout | base.html.twig, carte_sim/_inventory_list.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `carte_sim/edit.html.twig` | Écran / layout | base.html.twig, partials/header_card.html.twig, carte_sim/_form.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `carte_sim/index.html.twig` | Écran / layout | base.html.twig, partials/header_card.html.twig, partials/_stock_sync_form.html.twig, partials/empty_state.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `carte_sim/new.html.twig` | Écran / layout | base.html.twig, partials/header_card.html.twig, carte_sim/_form.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `carte_sim/show.html.twig` | Écran / layout | base.html.twig, partials/header_card.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `chapelet/scan.html.twig` | Écran / layout | base.html.twig, partials/empty_state.html.twig, partials/last_scan_details.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `chapelet/stock_list.html.twig` | Écran / layout | base.html.twig, partials/header_card.html.twig, partials/empty_state.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `chapelet_code_format/_form.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `chapelet_code_format/_modal_form.html.twig` | Fragment / composant | chapelet_code_format/_form.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `chapelet_code_format/_row.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `chapelet_code_format/edit.html.twig` | Écran / layout | base.html.twig, partials/header_card.html.twig, chapelet_code_format/_form.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `chapelet_code_format/index.html.twig` | Écran / layout | base.html.twig, chapelet_code_format/_row.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `chapelet_code_format/new.html.twig` | Écran / layout | base.html.twig, partials/header_card.html.twig, chapelet_code_format/_form.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `checkout/_actions.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `checkout/_card.html.twig` | Fragment / composant | interfaces_users/commande/_card_image.html.twig, shipping_address/_snapshot.html.twig, checkout/_actions.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `checkout/status.html.twig` | Écran / layout | base.html.twig, shipping_address/_snapshot.html.twig, checkout/_card.html.twig, checkout/_actions.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `commande/_delete_form.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `commande/_form.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `commande/_requested_items.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `commande/assupedit.html.twig` | Écran / layout | base.html.twig, commande/_form.html.twig, commande/_delete_form.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `commande/assupnew.html.twig` | Écran / layout | base.html.twig, commande/_form.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `commande/edit.html.twig` | Écran / layout | base.html.twig, partials/header_card.html.twig, commande/_form.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `commande/index.html.twig` | Écran / layout | base.html.twig, partials/header_card.html.twig, surprise/_badge.html.twig, commande/_delete_form.html.twig, partials/empty_state.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `commande/new.html.twig` | Écran / layout | base.html.twig, partials/header_card.html.twig, commande/_form.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `commande/show.html.twig` | Écran / layout | base.html.twig, shipping_address/_snapshot.html.twig, commande/_delete_form.html.twig | 1 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `commercial/emails/welcome.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `commercial/new.html.twig` | Écran / layout | base.html.twig, partials/header_card.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `components/_async_workspace.html.twig` | Fragment / composant | components/_reseller_quota.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `components/_entity_links.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `components/_portal_product_art.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `components/_reseller_quota.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `components/_reseller_quota_card.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `components/_reseller_quota_dialog.html.twig` | Fragment / composant | components/_reseller_quota_card.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `cookie/register_cookie.html.twig` | Fragment / composant |  | 0 inline / 1 blocs | À harmoniser / vérifier les inclusions |
| `emails/bonus/index.html.twig` | Email |  | 2 inline / 0 blocs | Document autonome, style de sortie conservé |
| `emails/quotas/quota_assigned.html.twig` | Email |  | 5 inline / 0 blocs | Document autonome, style de sortie conservé |
| `emails/quotas/quota_changed.html.twig` | Email |  | 0 inline / 0 blocs | Document autonome, style de sortie conservé |
| `emails/quotas/quota_increased.html.twig` | Email |  | 2 inline / 0 blocs | Document autonome, style de sortie conservé |
| `emails/quotas/quota_reduced.html.twig` | Email |  | 2 inline / 0 blocs | Document autonome, style de sortie conservé |
| `emails/usages/usage_reset.html.twig` | Email |  | 8 inline / 0 blocs | Document autonome, style de sortie conservé |
| `espace_users/index.html.twig` | Écran / layout | base.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `form/symboost_layout.html.twig` | Fragment / composant | bootstrap_5_layout.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `geoloc/index.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `interfaces_admin/_select_client_form.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `interfaces_admin/accueil/index.html.twig` | Fragment / composant | tournee/_dashboard.html.twig, _Sidebars/right/admin/stat_commande_by_status.html.twig, _Sidebars/right/admin/stat_quotas_by_client.html.twig, _Sidebars/right/admin/stat_stock_cartes_sim_by_type.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `interfaces_admin/advinced/select_client.html.twig` | Écran / layout | base.html.twig, interfaces_admin/_select_client_form.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `interfaces_admin/advinced/ventes_comptoir.html.twig` | Écran / layout | base.html.twig, interfaces_commercial/_delivery_summary.html.twig, partials/last_scan_details.html.twig, interfaces_commercial/_invoice_dialog.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `interfaces_admin/commandes_validation.html.twig` | Écran / layout | base.html.twig, partials/empty_state.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `interfaces_admin/commandes_validation_api.html.twig` | Écran / layout | base.html.twig, partials/last_scan_details.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `interfaces_admin/factures/_detail.html.twig` | Fragment / composant | surprise/_badge.html.twig, interfaces_admin/factures/_payment_method.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `interfaces_admin/factures/_generation_unavailable.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `interfaces_admin/factures/_payment_method.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `interfaces_admin/factures/_table.html.twig` | Fragment / composant | partials/empty_state.html.twig, surprise/_badge.html.twig | 2 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `interfaces_admin/factures/delivery.html.twig` | Écran / layout | base.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `interfaces_admin/factures/index.html.twig` | Écran / layout | base.html.twig, partials/header_card.html.twig, interfaces_admin/factures/_generation_unavailable.html.twig, interfaces_admin/factures/_table.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `interfaces_admin/factures/show.html.twig` | Écran / layout | base.html.twig, partials/header_card.html.twig, interfaces_admin/factures/_detail.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `interfaces_admin/import/import.html.twig` | Écran / layout | base.html.twig, partials/header_card.html.twig | 2 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `interfaces_admin/select_client.html.twig` | Écran / layout | base.html.twig, interfaces_admin/_select_client_form.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `interfaces_admin/user_commande_with_orders/index.html.twig` | Écran / layout | base.html.twig, partials/empty_state.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `interfaces_admin/users_count_no_code_client/index.html.twig` | Écran / layout | base.html.twig, partials/header_card.html.twig, partials/empty_state.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `interfaces_admin/ventes_comptoir.html.twig` | Écran / layout | base.html.twig, partials/last_scan_details.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `interfaces_commercial/_delivery_summary.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `interfaces_commercial/_invoice_dialog.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `interfaces_commercial/accueil/index.html.twig` | Fragment / composant | components/_portal_product_art.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `interfaces_commercial/clients.html.twig` | Écran / layout | base.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `interfaces_commercial/select_client.html.twig` | Écran / layout | base.html.twig, interfaces_admin/_select_client_form.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `interfaces_users/accueil/index.html.twig` | Fragment / composant | components/_portal_product_art.html.twig, surprise/_gift.html.twig, surprise/_badge.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `interfaces_users/bonus/bonus_manager.html.twig` | Écran / layout | base.html.twig, partials/empty_state.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `interfaces_users/carte_sim/list.html.twig` | Écran / layout | base.html.twig, partials/empty_state.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `interfaces_users/commande/_card_image.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `interfaces_users/commande/_list.html.twig` | Fragment / composant | partials/empty_state.html.twig, surprise/_badge.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `interfaces_users/commande/_product.html.twig` | Fragment / composant | interfaces_users/commande/_card_image.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `interfaces_users/commande/attente.html.twig` | Écran / layout | base.html.twig, interfaces_users/commande/_list.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `interfaces_users/commande/encours.html.twig` | Écran / layout | base.html.twig, interfaces_users/commande/_list.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `interfaces_users/commande/index.html.twig` | Écran / layout | base.html.twig, interfaces_users/commande/_list.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `interfaces_users/commande/new.html.twig` | Écran / layout | base.html.twig, interfaces_users/commande/_product.html.twig, interfaces_users/commande/_card_image.html.twig, shipping_address/_order_choice.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `interfaces_users/factures/etats/factures_etat.html.twig` | PDF | interfaces_admin/factures/_payment_method.html.twig | 2 inline / 1 blocs | Document autonome, style de sortie conservé |
| `interfaces_users/factures/index.html.twig` | Écran / layout | base.html.twig, interfaces_admin/factures/_table.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `interfaces_users/factures/show.html.twig` | Écran / layout | base.html.twig, interfaces_admin/factures/_detail.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `interfaces_users/lignes_commande/show.html.twig` | Écran / layout | base.html.twig, shipping_address/_snapshot.html.twig, surprise/_badge.html.twig, commande/_requested_items.html.twig, partials/empty_state.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `interfaces_users/profile/_header.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `interfaces_users/profile/edit.html.twig` | Écran / layout | base.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `interfaces_users/profile/index.html.twig` | Écran / layout | base.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `limitation/_delete_form.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `limitation/_form.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `limitation/edit.html.twig` | Écran / layout | base.html.twig, partials/header_card.html.twig, limitation/_form.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `limitation/index.html.twig` | Écran / layout | base.html.twig, partials/header_card.html.twig, limitation/_delete_form.html.twig, partials/empty_state.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `limitation/new.html.twig` | Écran / layout | base.html.twig, partials/header_card.html.twig, limitation/_form.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `limitation/show.html.twig` | Écran / layout | base.html.twig, partials/header_card.html.twig, limitation/_delete_form.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `maintenance/confirm.html.twig` | Écran / layout | base.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `map/map.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `partials/_flash_messages.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `partials/_stock_sync_form.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `partials/empty_state.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `partials/header_card.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `partials/last_scan_details.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `pending_sim_cards/_delete_form.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `pending_sim_cards/_form.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `pending_sim_cards/edit.html.twig` | Écran / layout | base.html.twig, partials/header_card.html.twig, pending_sim_cards/_form.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `pending_sim_cards/index.html.twig` | Écran / layout | base.html.twig, partials/_stock_sync_form.html.twig, partials/empty_state.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `pending_sim_cards/new.html.twig` | Écran / layout | base.html.twig, partials/header_card.html.twig, pending_sim_cards/_form.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `pending_sim_cards/show.html.twig` | Écran / layout | base.html.twig, pending_sim_cards/_delete_form.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `quota/_delete_form.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `quota/_form.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `quota/edit.html.twig` | Écran / layout | base.html.twig, partials/header_card.html.twig, quota/_form.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `quota/index.html.twig` | Écran / layout | base.html.twig, partials/header_card.html.twig, quota/_delete_form.html.twig, partials/empty_state.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `quota/new.html.twig` | Écran / layout | base.html.twig, partials/header_card.html.twig, quota/_form.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `quota/show.html.twig` | Écran / layout | base.html.twig, partials/header_card.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `registration/_stepper.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `registration/account_activation_email.html.twig` | Fragment / composant |  | 12 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `registration/account_approved_credentials_email.html.twig` | Fragment / composant |  | 18 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `registration/check_email.html.twig` | Écran / layout | registration/layout.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `registration/company.html.twig` | Écran / layout | registration/layout.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `registration/complete.html.twig` | Écran / layout | registration/layout.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `registration/confirmation_email.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `registration/details.html.twig` | Écran / layout | registration/layout.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `registration/email_verification.html.twig` | Fragment / composant |  | 18 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `registration/invalid_link.html.twig` | Écran / layout | registration/layout.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `registration/layout.html.twig` | Écran / layout | auth/layout.html.twig, registration/_stepper.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `registration/register.html.twig` | Écran / layout | registration/layout.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `reset_password/check_email.html.twig` | Écran / layout | auth/layout.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `reset_password/email.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `reset_password/request.html.twig` | Écran / layout | auth/layout.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `reset_password/reset.html.twig` | Écran / layout | auth/layout.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `security/access_denied.html.twig` | Écran / layout | base.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `security/login.html.twig` | Écran / layout | auth/layout.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `serial_generator/index.html.twig` | Écran / layout | base.html.twig, partials/header_card.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `shipping_address/_order_choice.html.twig` | Fragment / composant | shipping_address/_snapshot.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `shipping_address/_snapshot.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `shipping_address/form.html.twig` | Écran / layout | base.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `shipping_address/index.html.twig` | Écran / layout | base.html.twig, shipping_address/_snapshot.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `sim_type/_delete_form.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `sim_type/_form.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `sim_type/edit.html.twig` | Écran / layout | base.html.twig, partials/header_card.html.twig, sim_type/_form.html.twig, sim_type/_delete_form.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `sim_type/index.html.twig` | Écran / layout | base.html.twig, partials/header_card.html.twig, sim_type/_delete_form.html.twig, partials/empty_state.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `sim_type/new.html.twig` | Écran / layout | base.html.twig, partials/header_card.html.twig, sim_type/_form.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `sim_type/show.html.twig` | Écran / layout | base.html.twig, sim_type/_delete_form.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `surprise/_badge.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `surprise/_gift.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `surprise/_pagination.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `surprise/_status.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `surprise/_wins.html.twig` | Fragment / composant | partials/empty_state.html.twig, surprise/_badge.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `surprise/admin/index.html.twig` | Écran / layout | base.html.twig, partials/empty_state.html.twig, surprise/_status.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `surprise/admin/show.html.twig` | Écran / layout | base.html.twig, surprise/_status.html.twig, surprise/_wins.html.twig, surprise/_pagination.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `surprise/admin/wizard.html.twig` | Écran / layout | base.html.twig, surprise/_status.html.twig | 1 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `surprise/history.html.twig` | Écran / layout | base.html.twig, surprise/_wins.html.twig, surprise/_pagination.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `syma_business/index.html.twig` | Écran / layout | base.html.twig, interfaces_admin/accueil/index.html.twig, map/map.html.twig, interfaces_commercial/accueil/index.html.twig, interfaces_users/accueil/index.html.twig, partials/empty_state.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `syma_business_config/_database_reset.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `syma_business_config/_delete_form.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `syma_business_config/_form.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `syma_business_config/edit.html.twig` | Écran / layout | base.html.twig, partials/header_card.html.twig, syma_business_config/_form.html.twig, syma_business_config/_database_reset.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `syma_business_config/index.html.twig` | Écran / layout | base.html.twig, partials/header_card.html.twig, syma_business_config/_database_reset.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `syma_business_config/new.html.twig` | Écran / layout | base.html.twig, partials/header_card.html.twig, syma_business_config/_form.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `syma_business_config/show.html.twig` | Écran / layout | base.html.twig, syma_business_config/_delete_form.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `tournee/_active_tournees.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `tournee/_dashboard.html.twig` | Fragment / composant | tournee/_management_actions.html.twig | 1 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `tournee/_form.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `tournee/_management_actions.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `tournee/_metrics.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `tournee/generate.html.twig` | Écran / layout | base.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `tournee/index.html.twig` | Écran / layout | base.html.twig, tournee/_metrics.html.twig, tournee/_management_actions.html.twig, partials/empty_state.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `tournee/new.html.twig` | Écran / layout | base.html.twig, partials/header_card.html.twig, tournee/_form.html.twig, tournee/_active_tournees.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `tournee/show.html.twig` | Écran / layout | base.html.twig, partials/empty_state.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `user/_delete_form.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `user/_form.html.twig` | Fragment / composant |  | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `user/commerciaux.html.twig` | Écran / layout | base.html.twig, partials/header_card.html.twig, partials/empty_state.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `user/edit.html.twig` | Écran / layout | base.html.twig, partials/header_card.html.twig, user/_form.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `user/index.html.twig` | Écran / layout | base.html.twig, partials/header_card.html.twig, partials/empty_state.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `user/new.html.twig` | Écran / layout | base.html.twig, partials/header_card.html.twig, user/_form.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `user/revendeurs.html.twig` | Écran / layout | base.html.twig, partials/header_card.html.twig, partials/empty_state.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `user/show.html.twig` | Écran / layout | base.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `zone/edit.html.twig` | Écran / layout | base.html.twig, partials/header_card.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `zone/index.html.twig` | Écran / layout | base.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `zone/new.html.twig` | Écran / layout | base.html.twig, partials/header_card.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |
| `zone/show.html.twig` | Écran / layout | base.html.twig | 0 inline / 0 blocs | À harmoniser / vérifier les inclusions |

## Assets : CSS, JavaScript et contrôleurs Stimulus

| Fichier | Taille | Nature / audit |
|---|---:|---|
| `assets/app.js` | 7255 octets | Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js |
| `assets/bootstrap-icons/bootstrap-icons.css` | 85875 octets | Thème partagé ; hooks et événements conservés |
| `assets/bootstrap.js` | 6433 octets | Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js |
| `assets/controllers/account_notifications_controller.js` | 1821 octets | Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js |
| `assets/controllers/account_status_controller.js` | 4170 octets | Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js |
| `assets/controllers/admin_navigation_controller.js` | 2542 octets | Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js |
| `assets/controllers/ajax_action_controller.js` | 3748 octets | Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js |
| `assets/controllers/auth_transition_controller.js` | 1367 octets | Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js |
| `assets/controllers/bonus_redemption_controller.js` | 7531 octets | Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js |
| `assets/controllers/chapelet_code_format_list_controller.js` | 6509 octets | Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js |
| `assets/controllers/client_map_controller.js` | 8268 octets | Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js |
| `assets/controllers/client_search_controller.js` | 4144 octets | Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js |
| `assets/controllers/commercial_dashboard_controller.js` | 2551 octets | Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js |
| `assets/controllers/commercial_list_controller.js` | 1169 octets | Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js |
| `assets/controllers/company_lookup_controller.js` | 2785 octets | Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js |
| `assets/controllers/dashboard_charts_controller.js` | 15018 octets | Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js |
| `assets/controllers/database_reset_controller.js` | 5463 octets | Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js |
| `assets/controllers/delivery_list_controller.js` | 2034 octets | Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js |
| `assets/controllers/delivery_scanner_controller.js` | 20194 octets | Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js |
| `assets/controllers/field_invoice_controller.js` | 15502 octets | Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js |
| `assets/controllers/hello_controller.js` | 500 octets | Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js |
| `assets/controllers/image_preview_controller.js` | 1853 octets | Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js |
| `assets/controllers/invoice_payment_controller.js` | 2629 octets | Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js |
| `assets/controllers/invoice_workspace_controller.js` | 7368 octets | Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js |
| `assets/controllers/legacy_scan_controller.js` | 7056 octets | Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js |
| `assets/controllers/online_clients_controller.js` | 3954 octets | Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js |
| `assets/controllers/order_form_controller.js` | 20595 octets | Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js |
| `assets/controllers/orders_filter_controller.js` | 9913 octets | Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js |
| `assets/controllers/password_tools_controller.js` | 2934 octets | Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js |
| `assets/controllers/portal_navigation_controller.js` | 343 octets | Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js |
| `assets/controllers/reseller_dashboard_controller.js` | 3091 octets | Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js |
| `assets/controllers/reseller_quota_controller.js` | 8834 octets | Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js |
| `assets/controllers/sensitive_field_controller.js` | 1657 octets | Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js |
| `assets/controllers/sensitive_section_controller.js` | 1765 octets | Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js |
| `assets/controllers/sim_card_form_controller.js` | 479 octets | Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js |
| `assets/controllers/sim_card_import_controller.js` | 4479 octets | Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js |
| `assets/controllers/sim_card_publication_controller.js` | 6231 octets | Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js |
| `assets/controllers/sim_type_settings_controller.js` | 614 octets | Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js |
| `assets/controllers/stock_quantity_controller.js` | 1352 octets | Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js |
| `assets/controllers/stock_scanner_controller.js` | 10855 octets | Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js |
| `assets/controllers/stripe_checkout_controller.js` | 12072 octets | Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js |
| `assets/controllers/surprise_admin_controller.js` | 2050 octets | Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js |
| `assets/controllers/surprise_gift_controller.js` | 7489 octets | Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js |
| `assets/controllers/surprise_wizard_controller.js` | 3221 octets | Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js |
| `assets/controllers/tournee_creation_controller.js` | 2424 octets | Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js |
| `assets/controllers/tournee_position_controller.js` | 2980 octets | Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js |
| `assets/js/charts.js` | 205909 octets | Dépendance tierce ; ne pas modifier le code distribué |
| `assets/lib/async_ui.js` | 5195 octets | Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js |
| `assets/lib/async_workspace.js` | 24829 octets | Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js |
| `assets/lib/feedback.js` | 7461 octets | Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js |
| `assets/lib/gift_celebration.js` | 1032 octets | Cycle de vie / Ajax conservé ; graphiques centralisés dans chart_theme.js |
| `assets/styles/account_workspace.css` | 5650 octets | Thème partagé ; hooks et événements conservés |
| `assets/styles/admin_navigation.css` | 3532 octets | Thème partagé ; hooks et événements conservés |
| `assets/styles/app.css` | 168845 octets | Thème partagé ; hooks et événements conservés |
| `assets/styles/async_workspace.css` | 2802 octets | Thème partagé ; hooks et événements conservés |
| `assets/styles/checkout.css` | 20559 octets | Thème partagé ; hooks et événements conservés |
| `assets/styles/commercial_delivery.css` | 21591 octets | Thème partagé ; hooks et événements conservés |
| `assets/styles/commercial_home.css` | 5238 octets | Thème partagé ; hooks et événements conservés |
| `assets/styles/delivery_orders.css` | 8930 octets | Thème partagé ; hooks et événements conservés |
| `assets/styles/feedback.css` | 8446 octets | Thème partagé ; hooks et événements conservés |
| `assets/styles/maintenance.css` | 11224 octets | Thème partagé ; hooks et événements conservés |
| `assets/styles/order_detail.css` | 13683 octets | Thème partagé ; hooks et événements conservés |
| `assets/styles/order_wizard.css` | 28369 octets | Thème partagé ; hooks et événements conservés |
| `assets/styles/portal.css` | 10875 octets | Thème partagé ; hooks et événements conservés |
| `assets/styles/reseller_home.css` | 10808 octets | Thème partagé ; hooks et événements conservés |
| `assets/styles/reseller_quota.css` | 10455 octets | Thème partagé ; hooks et événements conservés |
| `assets/styles/shipping_address.css` | 2403 octets | Thème partagé ; hooks et événements conservés |
| `assets/styles/sim_catalog.css` | 8707 octets | Thème partagé ; hooks et événements conservés |
| `assets/styles/surprises.css` | 12865 octets | Thème partagé ; hooks et événements conservés |
| `assets/styles/territory_workspace.css` | 5029 octets | Thème partagé ; hooks et événements conservés |
| `assets/styles/tour_pilot.css` | 10950 octets | Thème partagé ; hooks et événements conservés |
| `assets/vendor/@hotwired/stimulus/stimulus.index.js` | 45804 octets | Dépendance tierce ; ne pas modifier le code distribué |
| `assets/vendor/@hotwired/turbo/turbo.index.js` | 76547 octets | Dépendance tierce ; ne pas modifier le code distribué |
| `assets/vendor/canvas-confetti/canvas-confetti.index.js` | 10965 octets | Dépendance tierce ; ne pas modifier le code distribué |
| `assets/vendor/chart.umd.min.js` | 205889 octets | Dépendance tierce ; ne pas modifier le code distribué |
| `assets/vendor/delegate-it/delegate-it.index.js` | 1538 octets | Dépendance tierce ; ne pas modifier le code distribué |
| `assets/vendor/path-to-regexp/path-to-regexp.index.js` | 6368 octets | Dépendance tierce ; ne pas modifier le code distribué |
| `assets/vendor/sweetalert2/sweetalert2.index.js` | 70901 octets | Dépendance tierce ; ne pas modifier le code distribué |
| `assets/vendor/swup/swup.index.js` | 21612 octets | Dépendance tierce ; ne pas modifier le code distribué |
| `assets/vendor/symboost-charts.js` | 205889 octets | Dépendance tierce ; ne pas modifier le code distribué |

## Constats et décisions

- Socle actuel : Bootstrap 5, AssetMapper, Stimulus, Turbo, DataTables ; pas de nouveau framework.
- Graphiques réellement utilisés : canvas natif dans dashboard_charts, SVG pour les tournées et indicateurs ; Chart.js distribué localement mais non importé par les écrans actifs. Aucun besoin d’ApexCharts.
- Typographie initiale : tailles de titres jusqu’à 44 px, graisses 700–800 et valeurs KPI jusqu’à 55 px ; aligner sur 20 / 17 / 15 px et 24–28 px.
- Prévisualisations aléatoires de graphiques : remplacer par un chargement sans valeur inventée.
- Styles de documents e-mail/PDF et géométrie dynamique (progressions, graphiques, cartes) : exceptions justifiées ; ne pas injecter le thème web dans les PDF.
- Interactions : conserver les sélecteurs existants, les champs flottants Symfony, CSRF, propriétaires, confirmations et absence de rejeu automatique des écritures.

## Checklist des phases

- [x] Inventaire routes, contrôleurs, templates, fragments et assets
- [x] Incohérences et bibliothèque graphique identifiées
- [ ] Tokens et variables Bootstrap reliés
- [ ] Classes partagées et composants Twig appliqués
- [ ] Thème graphique et chargement sans valeurs fictives
- [ ] Pilotage des tournées compact
- [ ] Layouts / navigation / tableaux de bord
- [ ] Modules métier / formulaires / modales
- [ ] Responsive et accessibilité
- [ ] Nettoyage des styles confirmés
- [ ] Tests fonctionnels et audit visuel final
- [ ] Documentation et limites explicites

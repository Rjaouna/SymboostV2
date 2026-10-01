import { startStimulusApp } from '@symfony/stimulus-bundle';
import ClientMapController from './controllers/client_map_controller.js';
import DashboardChartsController from './controllers/dashboard_charts_controller.js';
import OrderFormController from './controllers/order_form_controller.js';
import ResellerDashboardController from './controllers/reseller_dashboard_controller.js';

if (!window.__symBoostStimulusApp) {
    const app = startStimulusApp();
    app.register('client-map', ClientMapController);
    app.register('dashboard-charts', DashboardChartsController);
    app.register('order-form', OrderFormController);
    app.register('reseller-dashboard', ResellerDashboardController);
    window.__symBoostStimulusApp = app;
}


package app.espai.views;

import app.espai.search.EventIndexManager;
import app.espai.search.ProductionIndexManager;
import jakarta.inject.Inject;
import jakarta.enterprise.context.RequestScoped;
import jakarta.inject.Named;
import java.io.IOException;

/**
 *
 * @author rborowski
 */
@Named
@RequestScoped
public class MaintenanceView {

  @Inject
  private ProductionIndexManager productionIndexManager;
  
  @Inject
  private EventIndexManager eventIndexManager;

  public void reindexProductions() throws IOException {
    productionIndexManager.reindex();
  }
  
  public void reindexEvents() throws IOException {
    eventIndexManager.reindex();
  }

}

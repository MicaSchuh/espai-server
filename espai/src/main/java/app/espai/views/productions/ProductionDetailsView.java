package app.espai.views.productions;

import app.espai.RequestParameters;
import app.espai.dao.Productions;
import app.espai.model.Production;
import app.espai.views.BaseView;
import jakarta.annotation.PostConstruct;
import jakarta.inject.Inject;
import jakarta.enterprise.context.RequestScoped;
import jakarta.inject.Named;
import jakarta.ws.rs.NotFoundException;
import java.io.Serializable;

/**
 *
 * @author rborowski
 */
@Named
@RequestScoped
public class ProductionDetailsView extends BaseView implements Serializable {

  @Inject
  private Productions productions;

  private Production production;

  @PostConstruct
  public void init() {

    Long productionId = RequestParameters.getParameterAsLong("productionId");
    if (productionId != null) {
      setProduction(productions.get(productionId));

      if (getProduction() == null) {
        throw new NotFoundException("Production not found.");
      }
    }    
  }

  //<editor-fold defaultstate="collapsed" desc="Getters and Setters">
  /**
   * @return the production
   */
  public Production getProduction() {
    return production;
  }
  
  /**
   * @param production the production to set
   */
  public void setProduction(Production production) {
    this.production = production;
  }
  //</editor-fold>
}
